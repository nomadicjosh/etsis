<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\TermCensusRepository;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlTermCensusRepository implements TermCensusRepository
{
    private const array ROW_COLUMNS = ['id', 'snapshot_id', 'term_id', 'term_code', 'census_on', 'student_id',
        'pursuit_id', 'program_code', 'program_title', 'status', 'credits_milli', 'enrollment_count',
        'classification_code', 'classification_title', 'policy_source'];

    public function __construct(private SqlRecords $sql)
    {
    }

    private function q(string $name): string
    {
        return $this->sql->quote($name);
    }

    private function termSelect(): string
    {
        $q = $this->q(...);
        return 'SELECT t.' . $q('id') . ' AS id, t.' . $q('code') . ' AS code, c.' . $q('name') . ' AS name, t.'
        . $q('starts_on') . ' AS starts_on, t.' . $q('ends_on') . ' AS ends_on, d.' . $q('census_on')
        . ' AS census_on FROM ' . $q('sis_terms') . ' t LEFT JOIN ' . $q('sis_term_calendar') . ' c ON c.'
        . $q('id') . ' = t.' . $q('id') . ' LEFT JOIN ' . $q('sis_term_census_dates') . ' d ON d.' . $q('id')
        . ' = t.' . $q('id');
    }

    /** @param array<string,mixed> $row */
    private function termRow(array $row): array
    {
        return ['id' => (string) $row['id'], 'code' => (string) $row['code'],
            'name' => (string) ($row['name'] ?? $row['code']), 'starts_on' => (string) $row['starts_on'],
            'ends_on' => (string) $row['ends_on'],
            'census_on' => $row['census_on'] === null ? null : (string) $row['census_on']];
    }

    public function term(EntityId $term): array
    {
        $row = $this->sql->fetch($this->termSelect() . ' WHERE t.' . $this->q('id') . ' = ?', [$term->value], 1)[0]
        ?? throw new RecordNotFoundException('Term not found.');
        $term = $this->termRow($row);
        unset($term['census_on']);
        return $term;
    }

    public function terms(string $search, int $offset, int $limit): array
    {
        $q = $this->q(...);
        $statement = $this->termSelect();
        $params = [];
        if ($search !== '') {
            $statement .= ' WHERE UPPER(t.' . $q('code') . ') LIKE ? ESCAPE ' . "'!'";
            $params[] = '%' . strtr(strtoupper($search), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }
        $statement .= ' ORDER BY t.' . $q('starts_on') . ' DESC, t.' . $q('id') . ' DESC';
        return array_map($this->termRow(...), $this->sql->fetchPage($statement, $params, $limit, $offset));
    }

    public function lockTerm(EntityId $term): void
    {
        $this->sql->lock('sis_terms', $term->value, 'code');
    }

    public function censusDate(EntityId $term): ?array
    {
        $row = $this->sql->rows('sis_term_census_dates', ['id' => $term->value], 1)[0] ?? null;
        return $row === null ? null : [
            'census_on' => $row['census_on'] === null ? null : (string) $row['census_on'],
            'version' => (int) $row['version'],
        ];
    }

    public function saveCensusDate(EntityId $term, ?string $censusOn, int $version, string $actor, string $at): void
    {
        $data = ['census_on' => $censusOn, 'version' => $version, 'updated_by' => $actor, 'updated_at' => $at];
        if ($this->censusDate($term) === null) {
            $this->sql->insert('sis_term_census_dates', ['id' => $term->value] + $data);
            return;
        }
        $this->sql->update('sis_term_census_dates', $data, ['id' => $term->value]);
    }

    public function dueTerms(string $before, int $limit): array
    {
        $q = $this->q(...);
        return array_map('strval', array_column($this->sql->fetch(
            'SELECT d.' . $q('id') . ' AS id FROM ' . $q('sis_term_census_dates') . ' d LEFT JOIN '
            . $q('sis_term_census_snapshots') . ' s ON s.' . $q('term_id') . ' = d.' . $q('id') . ' WHERE d.'
            . $q('census_on') . ' IS NOT NULL AND d.' . $q('census_on') . ' < ? AND (s.' . $q('id')
            . ' IS NULL OR s.' . $q('status') . ' <> ?) ORDER BY d.' . $q('census_on') . ', d.' . $q('id'),
            [$before, 'complete'],
            $limit,
        ), 'id'));
    }

    public function snapshot(EntityId $term): ?array
    {
        $row = $this->sql->rows('sis_term_census_snapshots', ['term_id' => $term->value], 1)[0] ?? null;
        if ($row === null) {
            return null;
        }
        foreach (['examined', 'headcount'] as $count) {
            $row[$count] = $row[$count] === null ? null : (int) $row[$count];
        }
        return $row;
    }

    public function startSnapshot(array $snapshot): void
    {
        $this->sql->insert('sis_term_census_snapshots', $snapshot);
    }

    public function students(EntityId $term, ?string $after, int $limit): array
    {
        $q = $this->q(...);
        $select = function (string $table) use ($q, $after): string {
            return 'SELECT ' . $q('student_id') . ' AS student_id FROM ' . $q($table) . ' WHERE ' . $q('term_id')
            . ' = ?' . ($after === null ? '' : ' AND ' . $q('student_id') . ' > ?');
        };
        $params = $after === null ? [$term->value, $term->value] : [$term->value, $after, $term->value, $after];
        return array_map('strval', array_column($this->sql->fetch(
            'SELECT DISTINCT ' . $q('student_id') . ' FROM (' . $select('sis_enrollments') . ' UNION '
            . $select('sis_registration_streams') . ') census_students ORDER BY ' . $q('student_id'),
            $params,
            $limit,
        ), 'student_id'));
    }

    public function primaryProgram(EntityId $student): ?array
    {
        $q = $this->q(...);
        $row = $this->sql->fetch(
            'SELECT a.' . $q('id') . ' AS pursuit_id, p.' . $q('id') . ' AS program_id, p.' . $q('code')
            . ' AS program_code, p.' . $q('title') . ' AS program_title FROM ' . $q('sis_students') . ' s JOIN '
            . $q('sis_student_programs') . ' a ON a.' . $q('student_id') . ' = s.' . $q('id') . ' AND a.'
            . $q('program_id') . ' = s.' . $q('primary_program_id') . ' JOIN ' . $q('sis_programs') . ' p ON p.'
            . $q('id') . ' = a.' . $q('program_id') . ' WHERE s.' . $q('id') . ' = ? AND a.' . $q('status')
            . ' = ?',
            [$student->value, 'active'],
            1,
        )[0] ?? null;
        return $row === null ? null : array_map('strval', $row);
    }

    public function stage(array $row): void
    {
        if (
            $this->sql->rows(
                'sis_term_census_staging',
                ['snapshot_id' => $row['snapshot_id'], 'student_id' => $row['student_id']],
                1,
            ) !== []
        ) {
            return;
        }
        $this->sql->insert('sis_term_census_staging', $row);
    }

    public function advance(string $snapshot, ?string $cursor, int $examined): void
    {
        $q = $this->q(...);
        $this->sql->execute(
            'UPDATE ' . $q('sis_term_census_snapshots') . ' SET ' . $q('resume_after') . ' = ?, '
            . $q('examined') . ' = ' . $q('examined') . ' + ? WHERE ' . $q('id') . ' = ?',
            [$cursor, $examined, $snapshot],
        );
    }

    public function publish(string $snapshot, string $at): int
    {
        $q = $this->q(...);
        $columns = implode(', ', array_map($q, self::ROW_COLUMNS));
        $this->sql->execute(
            'INSERT INTO ' . $q('sis_term_census_enrollments') . ' (' . $columns . ') SELECT ' . $columns . ' FROM '
            . $q('sis_term_census_staging') . ' WHERE ' . $q('snapshot_id') . ' = ?',
            [$snapshot],
        );
        $this->sql->execute(
            'DELETE FROM ' . $q('sis_term_census_staging') . ' WHERE ' . $q('snapshot_id') . ' = ?',
            [$snapshot],
        );
        $headcount = (int) ($this->sql->fetch(
            'SELECT COUNT(*) AS n FROM ' . $q('sis_term_census_enrollments') . ' WHERE ' . $q('snapshot_id')
            . ' = ? AND ' . $q('status') . ' = ?',
            [$snapshot, 'counted'],
        )[0]['n'] ?? 0);
        $this->sql->update(
            'sis_term_census_snapshots',
            ['status' => 'complete', 'headcount' => $headcount, 'completed_at' => $at],
            ['id' => $snapshot],
        );
        return $headcount;
    }

    public function counts(string $snapshot): array
    {
        $q = $this->q(...);
        $rows = $this->sql->fetch(
            'SELECT ' . $q('status') . ', ' . $q('classification_code') . ', ' . $q('classification_title')
            . ', COUNT(*) AS students FROM ' . $q('sis_term_census_enrollments') . ' WHERE ' . $q('snapshot_id')
            . ' = ? GROUP BY ' . $q('status') . ', ' . $q('classification_code') . ', '
            . $q('classification_title') . ' ORDER BY ' . $q('status') . ', ' . $q('classification_code'),
            [$snapshot],
        );
        return array_map(static fn(array $r): array => [
            'status' => (string) $r['status'],
            'classification_code' => $r['classification_code'] === null ? null : (string) $r['classification_code'],
            'classification_title' => $r['classification_title'] === null
                ? null : (string) $r['classification_title'],
            'students' => (int) $r['students'],
        ], $rows);
    }

    public function rows(string $snapshot, int $offset, int $limit): array
    {
        $q = $this->q(...);
        $rows = $this->sql->fetchPage(
            'SELECT e.' . $q('student_id') . ' AS student_id, p.' . $q('id') . ' AS person_id, i.'
            . $q('institutional_id') . ' AS institutional_id, p.' . $q('given_name') . ' AS given_name, p.'
            . $q('family_name') . ' AS family_name, e.' . $q('program_code') . ' AS program_code, e.'
            . $q('status') . ' AS status, e.' . $q('credits_milli') . ' AS credits_milli, e.'
            . $q('enrollment_count') . ' AS enrollment_count, e.' . $q('classification_code')
            . ' AS classification_code, e.' . $q('classification_title') . ' AS classification_title FROM '
            . $q('sis_term_census_enrollments') . ' e JOIN ' . $q('sis_students') . ' s ON s.' . $q('id')
            . ' = e.' . $q('student_id') . ' JOIN ' . $q('sis_persons') . ' p ON p.' . $q('id') . ' = s.'
            . $q('person_id') . ' LEFT JOIN ' . $q('sis_person_identifiers') . ' i ON i.' . $q('person_id')
            . ' = p.' . $q('id') . ' WHERE e.' . $q('snapshot_id') . ' = ? ORDER BY e.' . $q('student_id'),
            [$snapshot],
            $limit,
            $offset,
        );
        return array_map(static fn(array $r): array => [
            'student_id' => (string) $r['student_id'],
            'person_id' => (string) $r['person_id'],
            'institutional_id' => $r['institutional_id'] === null ? null : (string) $r['institutional_id'],
            'given_name' => (string) $r['given_name'],
            'family_name' => (string) $r['family_name'],
            'program_code' => $r['program_code'] === null ? null : (string) $r['program_code'],
            'status' => (string) $r['status'],
            'credits_milli' => $r['credits_milli'] === null ? null : (int) $r['credits_milli'],
            'enrollment_count' => (int) $r['enrollment_count'],
            'classification_code' => $r['classification_code'] === null ? null : (string) $r['classification_code'],
            'classification_title' => $r['classification_title'] === null
                ? null : (string) $r['classification_title'],
        ], $rows);
    }
}
