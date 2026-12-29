<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Advising\Repository\AdvisingRetentionRepository;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlAdvisingRetentionRepository implements AdvisingRetentionRepository
{
    private const string POLICY = 'sis_advising_retention_policy';
    private const string POLICY_ID = '00000000000000000000000000';
    private const string QUEUE = 'sis_advising_retention_queue';
    private const string HOLDS = 'sis_advising_legal_holds';
    private const string DECISIONS = 'sis_advising_retention_decisions';
    private const string CHECKINS = 'sis_advising_checkins';
    private const string APPOINTMENTS = 'sis_advising_appointments';
    private const string UPDATES = 'sis_advising_updates';
    private const string REMINDERS = 'sis_advising_appointment_reminders';
    private const string COPIES = 'sis_advising_recovery_copies';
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
            'years' => (int) ($row['years'] ?? 5),
            'version' => (int) ($row['version'] ?? 0),
            'updated_at' => (int) ($row['updated_at'] ?? 0),
            'scan_after' => isset($row['scan_after']) && $row['scan_after'] !== '' ? (string) $row['scan_after'] : null,
        ];
    }

    public function savePolicy(int $years, int $version, EntityId $actor, int $now): bool
    {
        return $this->sql->update(
            self::POLICY,
            ['years' => $years, 'version' => $version + 1, 'updated_by' => $actor->value, 'updated_at' => $now],
            ['id' => self::POLICY_ID, 'version' => $version],
        ) === 1;
    }

    public function saveScanCursor(?string $after): void
    {
        $this->sql->update(self::POLICY, ['scan_after' => $after], ['id' => self::POLICY_ID]);
    }

    public function studentsWithRecords(?string $after, int $limit): array
    {
        $q = $this->sql->quote(...);
        $sid = $q('student_id');
        $inner = 'SELECT ' . $sid . ' FROM ' . $q(self::CHECKINS) . ' UNION SELECT ' . $sid . ' FROM '
        . $q(self::APPOINTMENTS);
        $sql = 'SELECT r.' . $sid . ' AS ' . $sid . ' FROM (' . $inner . ') r';
        $args = [];
        if ($after !== null) {
            $sql .= ' WHERE r.' . $sid . ' > ?';
            $args[] = $after;
        }
        $rows = $this->sql->fetch($sql . ' ORDER BY r.' . $sid, $args, $limit);
        return array_map(static fn (array $row): string => (string) $row['student_id'], $rows);
    }

    public function basis(EntityId $student, string $today): array
    {
        $q = $this->sql->quote(...);
        $marks = static fn (array $values): string => implode(', ', array_fill(0, count($values), '?'));
        $enrollments = 'FROM ' . $q('sis_enrollments') . ' e JOIN ' . $q('sis_terms') . ' t ON t.' . $q('id')
        . ' = e.' . $q('term_id') . ' WHERE e.' . $q('student_id') . ' = ? AND e.' . $q('status') . ' IN (';
        $last = $this->sql->fetch(
            'SELECT MAX(t.' . $q('ends_on') . ') AS ' . $q('last') . ' ' . $enrollments . $marks(self::ENROLLED) . ')',
            [$student->value, ...self::ENROLLED],
        )[0]['last'] ?? null;
        $now = $this->sql->fetch(
            'SELECT e.' . $q('id') . ' ' . $enrollments . $marks(self::CURRENT) . ') AND t.' . $q('ends_on') . ' >= ?',
            [$student->value, ...self::CURRENT, $today],
            1,
        ) !== [];
        $checkins = $this->sql->fetch(
            'SELECT COUNT(*) AS ' . $q('n') . ', MIN(' . $q('held_on') . ') AS ' . $q('first') . ', MAX('
            . $q('held_on') . ') AS ' . $q('held') . ', MAX(' . $q('recorded_on') . ') AS ' . $q('recorded')
            . ', MAX(' . $q('responded_on') . ') AS ' . $q('responded') . ', MAX(' . $q('resolved_on') . ') AS '
            . $q('resolved') . ' FROM ' . $q(self::CHECKINS) . ' WHERE ' . $q('student_id') . ' = ?',
            [$student->value],
        )[0];
        $appointments = $this->sql->fetch(
            'SELECT COUNT(*) AS ' . $q('n') . ', MIN(' . $q('starts_at') . ') AS ' . $q('first') . ', MAX('
            . $q('ends_at') . ') AS ' . $q('last') . ' FROM ' . $q(self::APPOINTMENTS) . ' WHERE '
            . $q('student_id') . ' = ?',
            [$student->value],
        )[0];
        $updates = $this->sql->fetch(
            'SELECT COUNT(*) AS ' . $q('n') . ', MAX(' . $q('recorded_at') . ') AS ' . $q('last') . ' FROM '
            . $q(self::UPDATES) . ' WHERE ' . $q('student_id') . ' = ?',
            [$student->value],
        )[0];
        $day = static fn (mixed $value): ?string => is_string($value) && preg_match('/\A\d{4}-\d{2}-\d{2}/', $value)
            ? substr($value, 0, 10) : null;
        $dates = array_filter(array_map($day, [
            $checkins['held'], $checkins['recorded'], $checkins['responded'], $checkins['resolved'],
            $appointments['last'], $updates['last'],
        ]));
        $firsts = array_filter(array_map($day, [$checkins['first'], $appointments['first']]));
        return [
            'last_enrolled_on' => $day($last),
            'enrolled_now' => $now,
            'latest_record_on' => $dates === [] ? null : max($dates),
            'earliest_on' => $firsts === [] ? null : min($firsts),
            'checkins' => (int) $checkins['n'],
            'appointments' => (int) $appointments['n'],
            'updates' => (int) $updates['n'],
        ];
    }

    public function queued(EntityId $id, bool $lock = false): ?array
    {
        return $lock ? $this->sql->current(self::QUEUE, $id->value)
        : $this->sql->rows(self::QUEUE, ['id' => $id->value], 1)[0] ?? null;
    }

    public function queuedFor(EntityId $student): ?array
    {
        return $this->sql->rows(self::QUEUE, ['student_id' => $student->value], 1)[0] ?? null;
    }

    public function saveQueued(array $row): void
    {
        $this->sql->insert(self::QUEUE, $row);
    }

    public function updateQueued(EntityId $id, int $version, array $changes): bool
    {
        return $this->sql->update(self::QUEUE, $changes, ['id' => $id->value, 'version' => $version]) === 1;
    }

    public function removePending(EntityId $student): int
    {
        $q = $this->sql->quote(...);
        return $this->sql->execute(
            'DELETE FROM ' . $q(self::QUEUE) . ' WHERE ' . $q('student_id') . ' = ? AND ' . $q('state') . ' = ?',
            [$student->value, 'pending'],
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

    public function students(array $students): array
    {
        if ($students === []) {
            return [];
        }
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT s.' . $q('id') . ' AS ' . $q('id') . ', p.' . $q('given_name') . ' AS ' . $q('given') . ', p.'
            . $q('family_name') . ' AS ' . $q('family') . ', i.' . $q('institutional_id') . ' AS '
            . $q('institutional_id') . ' FROM ' . $q('sis_students') . ' s JOIN ' . $q('sis_persons') . ' p ON p.'
            . $q('id') . ' = s.' . $q('person_id') . ' LEFT JOIN ' . $q('sis_person_identifiers') . ' i ON i.'
            . $q('person_id') . ' = p.' . $q('id') . ' WHERE s.' . $q('id') . ' IN ('
            . implode(', ', array_fill(0, count($students), '?')) . ')',
            array_values($students),
            count($students) + 1,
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

    public function studentByInstitutionalId(string $institutionalId): ?string
    {
        $q = $this->sql->quote(...);
        $row = $this->sql->fetch(
            'SELECT s.' . $q('id') . ' AS ' . $q('id') . ' FROM ' . $q('sis_person_identifiers') . ' i JOIN '
            . $q('sis_students') . ' s ON s.' . $q('person_id') . ' = i.' . $q('person_id') . ' WHERE i.'
            . $q('institutional_id') . ' = ?',
            [$institutionalId],
            1,
        )[0] ?? null;
        return $row === null ? null : (string) $row['id'];
    }

    public function studentExists(EntityId $student): bool
    {
        return $this->sql->rows('sis_students', ['id' => $student->value], 1) !== [];
    }

    public function lockStudent(EntityId $student): void
    {
        $this->sql->lock('sis_students', $student->value, 'person_id');
    }

    public function activeHold(EntityId $student): ?array
    {
        return $this->sql->rows(self::HOLDS, ['student_id' => $student->value, 'state' => 'active'], 1)[0] ?? null;
    }

    public function latestReleasedHold(EntityId $student): ?array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q(self::HOLDS) . ' WHERE ' . $q('student_id') . ' = ? AND ' . $q('state')
            . ' = ? ORDER BY ' . $q('released_at') . ' DESC, ' . $q('id') . ' DESC',
            [$student->value, 'released'],
            1,
        )[0] ?? null;
    }

    public function hold(EntityId $id, bool $lock = false): ?array
    {
        return $lock ? $this->sql->current(self::HOLDS, $id->value)
        : $this->sql->rows(self::HOLDS, ['id' => $id->value], 1)[0] ?? null;
    }

    public function activeHolds(int $limit): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q(self::HOLDS) . ' WHERE ' . $q('state') . ' = ? ORDER BY ' . $q('placed_at')
            . ', ' . $q('id'),
            ['active'],
            $limit,
        );
    }

    public function placeHold(array $row): void
    {
        $this->sql->insert(self::HOLDS, $row);
    }

    public function releaseHold(EntityId $id, int $version, array $changes): bool
    {
        return $this->sql->update(
            self::HOLDS,
            [...$changes, 'state' => 'released', 'version' => $version + 1],
            ['id' => $id->value, 'version' => $version, 'state' => 'active'],
        ) === 1;
    }

    public function decision(EntityId $operation): ?array
    {
        return $this->sql->rows(self::DECISIONS, ['id' => $operation->value], 1)[0] ?? null;
    }

    public function recordDecision(array $row): void
    {
        $this->sql->insert(self::DECISIONS, $row);
    }

    public function disposed(EntityId $student): bool
    {
        return $this->sql->rows(self::DECISIONS, ['student_id' => $student->value, 'action' => 'dispose'], 1) !== [];
    }

    public function dispose(EntityId $student): array
    {
        $q = $this->sql->quote(...);
        $checkins = $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q(self::CHECKINS) . ' WHERE ' . $q('student_id') . ' = ?',
            [$student->value],
        );
        $appointments = $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q(self::APPOINTMENTS) . ' WHERE ' . $q('student_id') . ' = ?',
            [$student->value],
        );
        $copies = 'DELETE FROM ' . $q(self::COPIES) . ' WHERE ' . $q('kind') . ' = ? AND ' . $q('record_id') . ' = ?';
        foreach ($checkins as $row) {
            $this->sql->execute($copies, ['checkin', (string) $row['id']]);
        }
        foreach ($appointments as $row) {
            $this->sql->execute($copies, ['appointment', (string) $row['id']]);
        }
        $by = ' WHERE ' . $q('student_id') . ' = ?';
        // Personal notices point at check-ins, so they go first.
        $updates = $this->sql->execute('DELETE FROM ' . $q(self::UPDATES) . $by, [$student->value]);
        $removedCheckins = $this->sql->execute('DELETE FROM ' . $q(self::CHECKINS) . $by, [$student->value]);
        // Reminder delivery records point at appointments; they hold no message and are simply removed with them.
        if ($this->sql->tableExists(self::REMINDERS)) {
            $this->sql->execute('DELETE FROM ' . $q(self::REMINDERS) . $by, [$student->value]);
        }
        $removedAppointments = $this->sql->execute('DELETE FROM ' . $q(self::APPOINTMENTS) . $by, [$student->value]);
        return ['checkins' => $removedCheckins, 'appointments' => $removedAppointments, 'updates' => $updates];
    }
}
