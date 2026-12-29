<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Admissions\AdmissionCasework;
use Domain\Admissions\AdmissionChecklistPreset;
use Domain\Admissions\Repository\AdmissionCaseworkRepository;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Throwable;
use UnexpectedValueException;

final readonly class SqlAdmissionCaseworkRepository implements AdmissionCaseworkRepository
{
    public const string CASE_COPIES = 'sis_admission_case_recovery_copies';
    public const string PRESET_COPIES = 'sis_admission_checklist_recovery_copies';

    public function __construct(private SqlRecords $sql, private MessageCipher $cipher)
    {
    }

    public function find(EntityId $application): ?array
    {
        $row = $this->sql->current('sis_admission_cases', $application->value, 'application_id');
        if ($row === null) {
            return null;
        }
        try {
            ['case' => $case, 'request_hash' => $hash] = $this->retainedCase($application, $row);
            if (
                $case->assignedTo?->value !== $row['assigned_to'] || $case->values['office'] !== $row['office']
                || $case->values['work_status'] !== $row['work_status'] || $case->nextDueOn() !== $row['next_due_on']
            ) {
                throw new UnexpectedValueException();
            }
            return ['case' => $case, 'request_hash' => $hash];
        } catch (Throwable) {
            throw new UnexpectedValueException('Application casework is unavailable.');
        }
    }

    public function retainedCase(
        EntityId $application,
        #[\SensitiveParameter] array $row,
        bool $requireMatchingVersion = true,
    ): array {
        $snapshot = $this->open($row['encrypted_payload']);
        if (!is_array($snapshot['facts'] ?? null) || !$this->validHash($snapshot['request_hash'] ?? null)) {
            throw new UnexpectedValueException();
        }
        $facts = $snapshot['facts'];
        if (
            !array_key_exists('assigned_to', $facts) || !is_int($facts['version'] ?? null)
            || $facts['version'] < 1 || (!is_string($facts['assigned_to']) && $facts['assigned_to'] !== null)
        ) {
            throw new UnexpectedValueException();
        }
        $case = AdmissionCasework::fromInput(
            $application,
            array_diff_key($facts, array_flip(['application_id', 'assigned_to', 'version'])),
            $facts['assigned_to'] === null ? null : new EntityId($facts['assigned_to']),
            $facts['version']
        );
        if (
            $case->facts() !== $facts ||
            ($requireMatchingVersion && $case->version !== (int) $row['version'])
        ) {
            throw new UnexpectedValueException();
        }
        return ['case' => $case, 'request_hash' => $snapshot['request_hash']];
    }

    public function save(AdmissionCasework $case, int $expected, EntityId $actor, string $at, string $requestHash): void
    {
        $values = ['assigned_to' => $case->assignedTo?->value, 'office' => $case->values['office'],
            'work_status' => $case->values['work_status'], 'next_due_on' => $case->nextDueOn(),
            'encrypted_payload' => $this->cipher->seal(json_encode(['facts' => $case->facts(),
                'request_hash' => $requestHash], JSON_THROW_ON_ERROR)),
            'version' => $case->version, 'updated_by' => $actor->value, 'updated_at' => $at];
        if ($expected === 0) {
            $this->assertNoCopy(self::CASE_COPIES, $case->application);
            $this->sql->insert('sis_admission_cases', ['id' => EntityId::generate()->value,
                'application_id' => $case->application->value] + $values);
        } elseif (
            $this->sql->update(
                'sis_admission_cases',
                $values,
                ['application_id' => $case->application->value, 'version' => $expected]
            ) !== 1
        ) {
            throw new ConcurrentModificationException('Reload the application casework.');
        }
        $row = $this->sql->current('sis_admission_cases', $case->application->value, 'application_id');
        $this->capture(self::CASE_COPIES, $case->application, $row);
    }

    public function preset(EntityId $id): ?array
    {
        $row = $this->sql->rows('sis_admission_checklists', ['id' => $id->value], 1)[0] ?? null;
        if ($row === null) {
            return null;
        }
        try {
            ['preset' => $preset, 'request_hash' => $hash] = $this->retainedPreset($id, $row);
            if (
                $preset->name !== $row['name'] || $preset->program?->value !== $row['program_id'] ||
                $preset->enabled !== (bool) $row['enabled']
            ) {
                throw new UnexpectedValueException();
            }
            return ['preset' => $preset, 'request_hash' => $hash];
        } catch (Throwable) {
            throw new UnexpectedValueException('Checklist preset is unavailable.');
        }
    }

    public function retainedPreset(
        EntityId $id,
        #[\SensitiveParameter] array $row,
        bool $requireMatchingVersion = true,
    ): array {
        $facts = $this->open($row['encrypted_definition']);
        if (
            !is_array($facts['values'] ?? null) || !is_int($facts['version'] ?? null)
            || !$this->validHash($facts['request_hash'] ?? null)
        ) {
            throw new UnexpectedValueException();
        }
        $preset = AdmissionChecklistPreset::fromInput($id, $facts['values'], $facts['version']);
        if (
            $facts !== ['id' => $id->value, 'version' => $preset->version, 'values' => $preset->values(),
            'request_hash' => $facts['request_hash']]
            || ($requireMatchingVersion && $preset->version !== (int) $row['version'])
        ) {
            throw new UnexpectedValueException();
        }
        return ['preset' => $preset, 'request_hash' => $facts['request_hash']];
    }

    public function savePreset(
        AdmissionChecklistPreset $preset,
        int $expected,
        EntityId $actor,
        string $at,
        string $hash
    ): void {
        $values = ['name' => $preset->name, 'program_id' => $preset->program?->value,
            'enabled' => (int) $preset->enabled,
            'version' => $preset->version, 'updated_by' => $actor->value, 'updated_at' => $at,
            'encrypted_definition' => $this->cipher->seal(json_encode(['id' => $preset->id->value,
                'version' => $preset->version, 'values' => $preset->values(),
                'request_hash' => $hash], JSON_THROW_ON_ERROR))];
        if ($expected === 0) {
            $this->assertNoCopy(self::PRESET_COPIES, $preset->id);
            $this->sql->insert('sis_admission_checklists', ['id' => $preset->id->value] + $values);
        } elseif (
            $this->sql->update(
                'sis_admission_checklists',
                $values,
                ['id' => $preset->id->value, 'version' => $expected]
            ) !== 1
        ) {
            throw new ConcurrentModificationException('Reload the checklist preset.');
        }
        $row = $this->sql->current('sis_admission_checklists', $preset->id->value);
        $this->capture(self::PRESET_COPIES, $preset->id, $row);
    }

    public function openRecoveryCopy(string $scope, EntityId $id, #[\SensitiveParameter] array $copy): array
    {
        $data = $this->open($copy['sealed_data'], 4194304);
        if (
            $copy['id'] !== $id->value || ($data['scope'] ?? null) !== $scope ||
            ($data['id'] ?? null) !== $id->value || !is_array($data['row'] ?? null)
        ) {
            throw new UnexpectedValueException('Casework recovery copy could not be verified.');
        }
        return $data['row'];
    }

    public function rebuildRecoveryCopy(
        string $scope,
        EntityId $id,
        #[\SensitiveParameter] array $row,
        #[\SensitiveParameter] ?array $before,
    ): void {
        $key = ['id' => $id->value];
        $values = $this->sealCopy($scope, $id, $row);
        if ($before === null) {
            $this->sql->insert($scope, $key + $values);
        } elseif ($this->sql->update($scope, $values, $key + ['sealed_data' => $before['sealed_data']]) !== 1) {
            throw new ConcurrentModificationException('Admissions recovery copy changed.');
        }
    }

    private function assertNoCopy(string $scope, EntityId $id): void
    {
        if ($this->sql->rows($scope, ['id' => $id->value], 1) !== []) {
            throw new ConcurrentModificationException('Restore the retained admissions record before editing it.');
        }
    }

    private function capture(string $scope, EntityId $id, #[\SensitiveParameter] array $row): void
    {
        $key = ['id' => $id->value];
        $values = $this->sealCopy($scope, $id, $row);
        if ($this->sql->rows($scope, $key, 1) === []) {
            $this->sql->insert($scope, $key + $values);
        } elseif ($this->sql->update($scope, $values, $key) !== 1) {
            throw new ConcurrentModificationException('Admissions recovery copy changed.');
        }
    }

    private function sealCopy(string $scope, EntityId $id, #[\SensitiveParameter] array $row): array
    {
        return ['sealed_data' => $this->cipher->seal(json_encode([
            'scope' => $scope, 'id' => $id->value, 'row' => $row,
        ], JSON_THROW_ON_ERROR))];
    }

    public function lockPreset(EntityId $id): void
    {
        $this->sql->lock('sis_admission_checklists', $id->value, 'version');
    }
    public function lockActor(EntityId $actor): void
    {
        $this->sql->lock('users', $actor->value, 'user_id', 'user_id');
    }
    public function requireProgram(EntityId $program): void
    {
        $this->sql->one('sis_programs', ['id' => $program->value]);
    }

    public function presets(EntityId $program, string $search, ?EntityId $after, bool $includeDisabled): array
    {
        $q = $this->sql->quote(...);
        $where = ['(' . $q('program_id') . ' IS NULL OR ' . $q('program_id') . ' = ?)'];
        $args = [$program->value];
        if (!$includeDisabled) {
            $where[] = $q('enabled') . ' = ?';
            $args[] = 1;
        }
        if ($search !== '') {
            $where[] = 'LOWER(' . $q('name') . ") LIKE ? ESCAPE '!'";
            $args[] = '%' . strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }
        if ($after !== null) {
            $where[] = $q('id') . ' < ?';
            $args[] = $after->value;
        }
        $columns = array_map($q, ['id', 'name', 'program_id', 'enabled', 'version']);
        return $this->sql->fetch('SELECT ' . implode(', ', $columns)
            . ' FROM ' . $q('sis_admission_checklists') . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY ' . $q('id') . ' DESC', $args, 21);
    }

    public function queue(
        ?EntityId $assignedTo,
        bool $unassigned,
        bool $dueOnly,
        string $today,
        ?EntityId $after
    ): array {
        $q = $this->sql->quote(...);
        // Applicant follow-ups and single-answer correction requests wait for an admissions reply; a decision
        // review flag waits for the office after answers were corrected following a recorded decision.
        $pending = '((SELECT COUNT(*) FROM ' . $q('sis_admission_change_requests') . ' r WHERE r.'
        . $q('application_id') . ' = a.' . $q('id') . ' AND r.' . $q('person_id') . ' = a.'
        . $q('person_id') . ' AND r.' . $q('status') . " = 'requested') + (SELECT COUNT(*) FROM "
        . $q('sis_application_answer_corrections') . ' ac WHERE ac.' . $q('application_id') . ' = a.' . $q('id')
        . ' AND ac.' . $q('person_id') . ' = a.' . $q('person_id') . ' AND ac.' . $q('status') . " = 'requested')"
        . ' + (SELECT COUNT(*) FROM ' . $q('sis_application_decision_reviews') . ' dr WHERE dr.'
        . $q('application_id') . ' = a.' . $q('id') . ' AND dr.' . $q('person_id') . ' = a.' . $q('person_id')
        . ' AND dr.' . $q('status') . " = 'open'))";
        $where = ['(c.' . $q('work_status') . ' IN (?, ?) OR ' . $pending . ' > 0)',
            '(a.' . $q('status') . ' <> ? OR ' . $pending . ' > 0)'];
        $args = ['open', 'waiting', 'withdrawn'];
        if ($assignedTo !== null) {
            $where[] = 'c.' . $q('assigned_to') . ' = ?';
            $args[] = $assignedTo->value;
        } elseif ($unassigned) {
            $where[] = 'c.' . $q('assigned_to') . ' IS NULL';
        }
        if ($dueOnly) {
            $where[] = 'c.' . $q('next_due_on') . ' <= ?';
            $args[] = $today;
        }
        if ($after !== null) {
            $where[] = 'a.' . $q('id') . ' < ?';
            $args[] = $after->value;
        }
        $columns = array_map(
            static fn(string $field): string => 'c.' . $q($field),
            ['assigned_to', 'office', 'work_status', 'next_due_on']
        );
        return $this->sql->fetch('SELECT a.' . $q('id') . ', a.' . $q('id') . ' AS ' . $q('application_id')
            . ', ' . implode(', ', $columns) . ', ' . $pending . ' AS ' . $q('requests_pending')
            . ', CASE WHEN c.' . $q('id') . ' IS NULL THEN 1 ELSE 0 END AS ' . $q('casework_missing')
            . ', p.' . $q('given_name') . ', p.' . $q('family_name') . ', i.' . $q('institutional_id')
            . ' FROM ' . $q('sis_applications') . ' a LEFT JOIN ' . $q('sis_admission_cases') . ' c ON a.'
            . $q('id') . ' = c.' . $q('application_id') . ' JOIN ' . $q('sis_persons') . ' p ON p.'
            . $q('id') . ' = a.' . $q('person_id') . ' JOIN ' . $q('sis_person_identifiers') . ' i ON i.'
            . $q('person_id') . ' = p.' . $q('id') . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY a.' . $q('id') . ' DESC', $args, 21);
    }

    private function validHash(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }

    /** @return array<string,mixed> */
    private function open(#[\SensitiveParameter] mixed $ciphertext, int $limit = 1048576): array
    {
        if (!is_string($ciphertext) || strlen($ciphertext) > $limit) {
            throw new UnexpectedValueException();
        }
        $value = json_decode($this->cipher->open($ciphertext), true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($value)) {
            throw new UnexpectedValueException();
        }
        return $value;
    }
}
