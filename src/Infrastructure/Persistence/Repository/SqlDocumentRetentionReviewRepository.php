<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Admissions\Repository\DocumentRetentionReviewRepository;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlDocumentRetentionReviewRepository implements DocumentRetentionReviewRepository
{
    private const string POLICY = 'sis_document_retention_policy';
    private const string POLICY_ID = '00000000000000000000000000';
    private const string QUEUE = 'sis_document_retention_queue';
    private const string DECISIONS = 'sis_document_retention_decisions';
    private const string DOCUMENTS = 'sis_admission_documents';
    /** Removed or approved for removal; everything else is still kept. */
    private const array GONE = ['purging', 'purged'];
    /** Registrations that count as enrollment: staff or self registered, or withdrawn after attending. */
    private const array ENROLLED = ['A', 'N', 'W'];
    private const array CURRENT = ['A', 'N'];

    public function __construct(private SqlRecords $sql)
    {
    }

    public function policy(bool $lock = false): array
    {
        $row = ($lock ? $this->sql->current(self::POLICY, self::POLICY_ID) : null)
        ?? $this->sql->rows(self::POLICY, ['id' => self::POLICY_ID], 1)[0] ?? null;
        return [
            'applicant_years' => (int) ($row['applicant_years'] ?? 3),
            'student_years' => (int) ($row['student_years'] ?? 5),
            'version' => (int) ($row['version'] ?? 0),
            'updated_at' => (int) ($row['updated_at'] ?? 0),
            'scan_after' => isset($row['scan_after']) && $row['scan_after'] !== '' ? (string) $row['scan_after'] : null,
        ];
    }

    public function savePolicy(int $applicantYears, int $studentYears, int $version, EntityId $actor, int $now): bool
    {
        return $this->sql->update(self::POLICY, [
            'applicant_years' => $applicantYears,
            'student_years' => $studentYears,
            'version' => $version + 1,
            'updated_by' => $actor->value,
            'updated_at' => $now,
        ], ['id' => self::POLICY_ID, 'version' => $version]) === 1;
    }

    public function saveScanCursor(?string $after): void
    {
        $this->sql->update(self::POLICY, ['scan_after' => $after], ['id' => self::POLICY_ID]);
    }

    public function peopleWithDocuments(?string $after, int $limit): array
    {
        $q = $this->sql->quote(...);
        $sql = 'SELECT DISTINCT ' . $q('person_id') . ' AS ' . $q('person_id') . ' FROM ' . $q(self::DOCUMENTS)
        . ' WHERE ' . $q('status') . ' NOT IN (?, ?)';
        $args = self::GONE;
        if ($after !== null) {
            $sql .= ' AND ' . $q('person_id') . ' > ?';
            $args[] = $after;
        }
        $rows = $this->sql->fetch($sql . ' ORDER BY ' . $q('person_id'), $args, $limit);
        return array_map(static fn (array $row): string => (string) $row['person_id'], $rows);
    }

    public function documents(EntityId $person): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q(self::DOCUMENTS) . ' WHERE ' . $q('person_id') . ' = ? AND ' . $q('status')
            . ' NOT IN (?, ?) ORDER BY ' . $q('created_at') . ', ' . $q('id'),
            [$person->value, ...self::GONE],
        );
    }

    public function applications(EntityId $person): array
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT ' . $q('id') . ', ' . $q('status') . ' FROM ' . $q('sis_applications') . ' WHERE '
            . $q('person_id') . ' = ? ORDER BY ' . $q('id'),
            [$person->value],
        );
        return array_map(
            static fn (array $row): array => ['id' => (string) $row['id'], 'status' => (string) $row['status']],
            $rows,
        );
    }

    public function enrollment(EntityId $person, string $today): array
    {
        $student = $this->sql->rows('sis_students', ['person_id' => $person->value], 1)[0]['id'] ?? null;
        if ($student === null) {
            return ['student' => false, 'last_enrolled_on' => null, 'enrolled_now' => false];
        }
        $q = $this->sql->quote(...);
        $marks = static fn (array $values): string => implode(', ', array_fill(0, count($values), '?'));
        $from = 'FROM ' . $q('sis_enrollments') . ' e JOIN ' . $q('sis_terms') . ' t ON t.' . $q('id')
        . ' = e.' . $q('term_id') . ' WHERE e.' . $q('student_id') . ' = ? AND e.' . $q('status') . ' IN (';
        $last = $this->sql->fetch(
            'SELECT MAX(t.' . $q('ends_on') . ') AS ' . $q('last') . ' ' . $from . $marks(self::ENROLLED) . ')',
            [(string) $student, ...self::ENROLLED],
        )[0]['last'] ?? null;
        $now = $this->sql->fetch(
            'SELECT e.' . $q('id') . ' ' . $from . $marks(self::CURRENT) . ') AND t.' . $q('ends_on') . ' >= ?',
            [(string) $student, ...self::CURRENT, $today],
            1,
        ) !== [];
        return [
            'student' => true,
            'last_enrolled_on' => is_string($last) && preg_match('/\A\d{4}-\d{2}-\d{2}/', $last) === 1
                ? substr($last, 0, 10) : null,
            'enrolled_now' => $now,
        ];
    }

    public function queued(EntityId $id, bool $lock = false): ?array
    {
        return ($lock ? $this->sql->current(self::QUEUE, $id->value) : null)
        ?? $this->sql->rows(self::QUEUE, ['id' => $id->value], 1)[0] ?? null;
    }

    public function queuedFor(EntityId $person): ?array
    {
        return $this->sql->rows(self::QUEUE, ['person_id' => $person->value], 1)[0] ?? null;
    }

    public function saveQueued(array $row): void
    {
        $this->sql->insert(self::QUEUE, $row);
    }

    public function updateQueued(EntityId $id, int $version, array $changes): bool
    {
        return $this->sql->update(self::QUEUE, $changes, ['id' => $id->value, 'version' => $version]) === 1;
    }

    public function removePending(EntityId $person): int
    {
        $q = $this->sql->quote(...);
        return $this->sql->execute(
            'DELETE FROM ' . $q(self::QUEUE) . ' WHERE ' . $q('person_id') . ' = ? AND ' . $q('state') . ' = ?',
            [$person->value, 'pending'],
        );
    }

    public function pending(?array $after, int $limit): array
    {
        $q = $this->sql->quote(...);
        $sql = 'SELECT * FROM ' . $q(self::QUEUE) . ' WHERE ' . $q('state') . ' = ?';
        $args = ['pending'];
        if ($after !== null) {
            $sql .= ' AND (' . $q('eligible_on') . ' > ? OR (' . $q('eligible_on') . ' = ? AND ' . $q('id')
            . ' > ?))';
            array_push($args, $after['eligible_on'], $after['eligible_on'], $after['id']);
        }
        return $this->sql->fetch($sql . ' ORDER BY ' . $q('eligible_on') . ', ' . $q('id'), $args, $limit);
    }

    public function people(array $people): array
    {
        if ($people === []) {
            return [];
        }
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT p.' . $q('id') . ' AS ' . $q('id') . ', p.' . $q('given_name') . ' AS ' . $q('given') . ', p.'
            . $q('family_name') . ' AS ' . $q('family') . ', i.' . $q('institutional_id') . ' AS '
            . $q('institutional_id') . ' FROM ' . $q('sis_persons') . ' p LEFT JOIN ' . $q('sis_person_identifiers')
            . ' i ON i.' . $q('person_id') . ' = p.' . $q('id') . ' WHERE p.' . $q('id') . ' IN ('
            . implode(', ', array_fill(0, count($people), '?')) . ')',
            array_values($people),
            count($people) + 1,
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['id']] = [
                'name' => trim(trim((string) $row['given']) . ' ' . trim((string) $row['family'])),
                'institutional_id' => isset($row['institutional_id']) ? (string) $row['institutional_id'] : null,
            ];
        }
        return $out;
    }

    public function decision(EntityId $operation): ?array
    {
        return $this->sql->rows(self::DECISIONS, ['id' => $operation->value], 1)[0] ?? null;
    }

    public function recordDecision(array $row): void
    {
        $this->sql->insert(self::DECISIONS, $row);
    }
}
