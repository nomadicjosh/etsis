<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StandingCorrectionReviewRepository;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlStandingCorrectionReviewRepository implements StandingCorrectionReviewRepository
{
    private const string TABLE = 'sis_standing_correction_reviews';
    private const array COLUMNS = ['id', 'student_id', 'pursuit_id', 'period_id', 'decision_operation_id', 'status',
        'version', 'original_definition_id', 'original_code', 'original_title', 'original_quality_milli',
        'original_credits_milli', 'baseline_quality_milli', 'baseline_credits_milli', 'corrected_quality_milli',
        'corrected_credits_milli', 'outcome', 'outcome_definition_id', 'outcome_code', 'outcome_title',
        'policy_version', 'gpa_basis', 'term_code', 'calculated_on', 'opened_at', 'refreshed_at', 'resolved_at',
        'resolved_by', 'resolution_operation_id', 'resolved_definition_id', 'resolved_code', 'resolved_title',
        'reason_ciphertext'];
    private const array INTEGERS = ['version', 'original_quality_milli', 'original_credits_milli',
        'baseline_quality_milli', 'baseline_credits_milli', 'corrected_quality_milli', 'corrected_credits_milli',
        'policy_version', 'opened_at', 'refreshed_at', 'resolved_at'];

    public function __construct(private SqlRecords $sql)
    {
    }

    public function dueStudents(int $limit): array
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT ' . $q('student_id') . ', MIN(' . $q('id') . ') AS ' . $q('first_id') . ' FROM '
            . $q('sis_standing_rechecks') . ' GROUP BY ' . $q('student_id') . ' ORDER BY ' . $q('first_id'),
            [],
            $limit,
        );
        return array_map(static fn(array $r): string => (string) $r['student_id'], $rows);
    }

    public function marks(EntityId $student, int $limit): array
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q('sis_standing_rechecks') . ' WHERE ' . $q('student_id')
            . ' = ? ORDER BY ' . $q('id'),
            [$student->value],
            $limit,
        );
        return array_map(static fn(array $r): string => (string) $r['id'], $rows);
    }

    public function clearMarks(array $ids): void
    {
        $q = $this->sql->quote(...);
        foreach (array_chunk($ids, 100) as $chunk) {
            $this->sql->execute(
                'DELETE FROM ' . $q('sis_standing_rechecks') . ' WHERE ' . $q('id') . ' IN ('
                . implode(', ', array_fill(0, count($chunk), '?')) . ')',
                array_values($chunk),
            );
        }
    }

    public function standingPursuits(EntityId $student): array
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT DISTINCT ' . $q('pursuit_id') . ' FROM ' . $q('sis_student_standing') . ' WHERE '
            . $q('student_id') . ' = ? ORDER BY ' . $q('pursuit_id'),
            [$student->value],
            25,
        );
        return array_map(static fn(array $r): string => (string) $r['pursuit_id'], $rows);
    }

    public function forPeriod(EntityId $pursuit, string $period): array
    {
        $q = $this->sql->quote(...);
        return array_map($this->normalize(...), $this->sql->fetch(
            'SELECT * FROM ' . $q(self::TABLE) . ' WHERE ' . $q('pursuit_id') . ' = ? AND ' . $q('period_id')
            . ' = ? ORDER BY ' . $q('id') . ' DESC',
            [$pursuit->value, new EntityId($period)->value],
            50,
        ));
    }

    public function openForPursuit(EntityId $pursuit): array
    {
        return array_map(
            $this->normalize(...),
            $this->sql->rows(self::TABLE, ['pursuit_id' => $pursuit->value, 'status' => 'open'], 100),
        );
    }

    public function find(EntityId $id): ?array
    {
        $row = $this->sql->rows(self::TABLE, ['id' => $id->value], 1)[0] ?? null;
        return $row === null ? null : $this->normalize($row);
    }

    public function insert(array $row): void
    {
        $this->sql->insert(self::TABLE, $row);
    }

    public function update(EntityId $id, int $expectedVersion, array $changes): bool
    {
        return $this->sql->update(
            self::TABLE,
            ['version' => $expectedVersion + 1] + $changes,
            ['id' => $id->value, 'version' => $expectedVersion],
        ) === 1;
    }

    public function page(string $status, int $offset, int $limit): array
    {
        $q = $this->sql->quote(...);
        $open = $status === 'open';
        $rows = $this->sql->fetchPage(
            'SELECT r.*, p.' . $q('id') . ' AS person_id, p.' . $q('given_name') . ' AS given_name, p.'
            . $q('family_name') . ' AS family_name, i.' . $q('institutional_id') . ' AS institutional_id, g.'
            . $q('code') . ' AS program_code FROM ' . $q(self::TABLE) . ' r JOIN ' . $q('sis_students')
            . ' s ON s.' . $q('id') . ' = r.' . $q('student_id') . ' JOIN ' . $q('sis_persons') . ' p ON p.'
            . $q('id') . ' = s.' . $q('person_id') . ' LEFT JOIN ' . $q('sis_person_identifiers') . ' i ON i.'
            . $q('person_id') . ' = p.' . $q('id') . ' JOIN ' . $q('sis_student_programs') . ' a ON a.' . $q('id')
            . ' = r.' . $q('pursuit_id') . ' JOIN ' . $q('sis_programs') . ' g ON g.' . $q('id') . ' = a.'
            . $q('program_id') . ' WHERE ' . ($open ? 'r.' . $q('status') . ' = ?' : 'r.' . $q('status') . ' <> ?')
            . ' ORDER BY ' . ($open ? 'r.' . $q('opened_at') . ', r.' . $q('id')
                : 'r.' . $q('resolved_at') . ' DESC, r.' . $q('id') . ' DESC'),
            ['open'],
            $limit,
            $offset,
        );
        return array_map(fn(array $r): array => $this->normalize($r) + [
            'person_id' => (string) $r['person_id'],
            'given_name' => (string) $r['given_name'],
            'family_name' => (string) $r['family_name'],
            'institutional_id' => $r['institutional_id'] === null ? null : (string) $r['institutional_id'],
            'program_code' => (string) $r['program_code'],
        ], $rows);
    }

    private function normalize(array $row): array
    {
        $out = [];
        foreach (self::COLUMNS as $key) {
            $value = $row[$key] ?? null;
            $out[$key] = $value === null ? null
            : (in_array($key, self::INTEGERS, true) ? (int) $value : (string) $value);
        }
        return $out;
    }
}
