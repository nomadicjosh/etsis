<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Import\Repository\CourseHistoryImportRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlCourseHistoryImportRepository implements CourseHistoryImportRepository
{
    public const string TABLE = 'sis_course_history_imports';

    public function __construct(private SqlRecords $sql)
    {
    }

    /** @param list<string> $values @return list<list<string>> */
    private static function chunks(array $values): array
    {
        return array_chunk(array_values(array_unique($values)), 200);
    }

    private static function marks(array $chunk): string
    {
        return implode(',', array_fill(0, count($chunk), '?'));
    }

    public function terms(array $codes): array
    {
        $found = [];
        $q = $this->sql->quote(...);
        foreach (self::chunks($codes) as $chunk) {
            $rows = $this->sql->fetch(
                'SELECT ' . $q('id') . ', ' . $q('code') . ', ' . $q('ends_on') . ' FROM ' . $q('sis_terms') .
                ' WHERE UPPER(' . $q('code') . ') IN (' . self::marks($chunk) . ')',
                $chunk,
                count($chunk) + 1,
            );
            foreach ($rows as $row) {
                $found[strtoupper($row['code'])] = ['id' => $row['id'], 'code' => $row['code'],
                    'ends_on' => (string) $row['ends_on']];
            }
        }
        return $found;
    }

    public function courses(array $codes): array
    {
        $found = [];
        $q = $this->sql->quote(...);
        foreach (self::chunks($codes) as $chunk) {
            $rows = $this->sql->fetch(
                'SELECT ' . $q('id') . ', ' . $q('code') . ', ' . $q('title') . ' FROM ' . $q('sis_courses') .
                ' WHERE UPPER(' . $q('code') . ') IN (' . self::marks($chunk) . ')',
                $chunk,
                count($chunk) * 2 + 1,
            );
            foreach ($rows as $row) {
                $found[strtoupper($row['code'])][] = ['id' => $row['id'], 'code' => $row['code'],
                    'title' => $row['title']];
            }
        }
        return $found;
    }

    public function institutions(array $codes): array
    {
        if (!$this->sql->tableExists('sis_external_institutions')) {
            return [];
        }
        $found = [];
        $q = $this->sql->quote(...);
        foreach (self::chunks($codes) as $chunk) {
            $rows = $this->sql->fetch(
                'SELECT ' . $q('id') . ', ' . $q('code') . ', ' . $q('name') . ' FROM ' .
                $q('sis_external_institutions') . ' WHERE UPPER(' . $q('code') . ') IN (' . self::marks($chunk) . ')',
                $chunk,
                count($chunk) * 2 + 1,
            );
            foreach ($rows as $row) {
                $found[strtoupper($row['code'])][] = ['id' => $row['id'], 'code' => $row['code'],
                    'name' => $row['name']];
            }
        }
        return $found;
    }

    public function importedStudents(string $source, array $keys): array
    {
        $found = [];
        $q = $this->sql->quote(...);
        foreach (self::chunks($keys) as $chunk) {
            $rows = $this->sql->fetch(
                'SELECT ' . $q('id') . ', ' . $q('external_id') . ', ' . $q('external_key') . ', ' . $q('state') .
                ', ' . $q('student_id') . ', ' . $q('assignment_id') . ' FROM ' . $q('sis_student_imports') .
                ' WHERE ' . $q('source') . ' = ? AND ' . $q('external_key') . ' IN (' . self::marks($chunk) . ')',
                [$source, ...$chunk],
                count($chunk) + 1,
            );
            foreach ($rows as $row) {
                $found[$row['external_key']][] = $row;
            }
        }
        return $found;
    }

    public function studentsByInstitutionalId(#[\SensitiveParameter] array $ids): array
    {
        $found = [];
        $q = $this->sql->quote(...);
        foreach (self::chunks($ids) as $chunk) {
            $rows = $this->sql->fetch(
                'SELECT i.' . $q('institutional_id') . ', s.' . $q('id') . ' AS ' . $q('student_id') . ', a.' .
                $q('id') . ' AS ' . $q('assignment_id') . ', g.' . $q('code') . ' AS ' . $q('program_code') .
                ' FROM ' . $q('sis_person_identifiers') . ' i JOIN ' . $q('sis_students') . ' s ON s.' .
                $q('person_id') . ' = i.' . $q('person_id') . ' JOIN ' . $q('sis_student_programs') . ' a ON a.' .
                $q('student_id') . ' = s.' . $q('id') . ' JOIN ' . $q('sis_programs') . ' g ON g.' . $q('id') .
                ' = a.' . $q('program_id') . ' WHERE i.' . $q('institutional_id') . ' IN (' . self::marks($chunk) .
                ') ORDER BY a.' . $q('id'),
                $chunk,
                count($chunk) * 10 + 1,
            );
            foreach ($rows as $row) {
                $found[$row['institutional_id']]['student_id'] = $row['student_id'];
                $found[$row['institutional_id']]['assignments'][] = ['id' => $row['assignment_id'],
                    'code' => $row['program_code']];
            }
        }
        return $found;
    }

    public function bySource(string $kind, string $source, array $keys): array
    {
        $found = [];
        $q = $this->sql->quote(...);
        foreach (self::chunks($keys) as $chunk) {
            $rows = $this->sql->fetch(
                'SELECT * FROM ' . $q(self::TABLE) . ' WHERE ' . $q('kind') . ' = ? AND ' . $q('source') .
                ' = ? AND ' . $q('external_key') . ' IN (' . self::marks($chunk) . ')',
                [$kind, $source, ...$chunk],
                count($chunk) + 1,
            );
            foreach ($rows as $row) {
                $found[$row['external_key']][] = $row;
            }
        }
        return $found;
    }

    public function attempts(array $students): array
    {
        $found = [];
        $q = $this->sql->quote(...);
        foreach (self::chunks($students) as $chunk) {
            $rows = $this->sql->fetch(
                'SELECT ' . $q('student_id') . ', ' . $q('course_id') . ', ' . $q('term_id') . ' FROM ' .
                $q('sis_academic_credits') . ' WHERE ' . $q('status') . " <> 'D' AND " . $q('student_id') .
                ' IN (' . self::marks($chunk) . ') UNION ALL SELECT ' . $q('student_id') . ', ' . $q('course_id') .
                ', ' . $q('term_id') . ' FROM ' . $q(self::TABLE) . ' WHERE ' . $q('state') .
                " = 'unverified' AND " . $q('student_id') . ' IN (' . self::marks($chunk) . ')',
                [...$chunk, ...$chunk],
                count($chunk) * 400 + 1,
            );
            foreach ($rows as $row) {
                $key = $row['student_id'] . '|' . $row['course_id'] . '|' . $row['term_id'];
                $found[$key] = ($found[$key] ?? 0) + 1;
            }
        }
        return $found;
    }

    public function record(EntityId $id): ?array
    {
        return $this->sql->rows(self::TABLE, ['id' => $id->value], 1)[0] ?? null;
    }

    public function lock(EntityId $id): ?array
    {
        return $this->sql->current(self::TABLE, $id->value);
    }

    public function insert(array $row): void
    {
        $this->sql->insert(self::TABLE, $row);
    }

    public function update(EntityId $id, int $version, array $changes): void
    {
        if ($this->sql->update(self::TABLE, $changes, ['id' => $id->value, 'version' => $version]) !== 1) {
            throw new ConcurrentModificationException('The imported course history changed. Review it again.');
        }
    }

    public function page(string $state, ?EntityId $job, ?EntityId $student, ?EntityId $after, int $limit): array
    {
        $q = $this->sql->quote(...);
        $where = ['i.' . $q('state') . ' = ?'];
        $parameters = [$state];
        foreach (['job_id' => $job, 'student_id' => $student] as $column => $value) {
            if ($value !== null) {
                $where[] = 'i.' . $q($column) . ' = ?';
                $parameters[] = $value->value;
            }
        }
        if ($after !== null) {
            $where[] = 'i.' . $q('id') . ' > ?';
            $parameters[] = $after->value;
        }
        return $this->sql->fetch(
            self::select($q) . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY i.' . $q('id'),
            $parameters,
            $limit
        );
    }

    public function unverifiedForStudent(EntityId $student, ?EntityId $job, int $limit): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            self::select($q) . ' WHERE i.' . $q('state') . " = 'unverified' AND i." . $q('student_id') . ' = ?' .
            ($job === null ? '' : ' AND i.' . $q('job_id') . ' = ?') . ' ORDER BY i.' . $q('id'),
            $job === null ? [$student->value] : [$student->value, $job->value],
            $limit,
        );
    }

    public function unverifiedStudentsInJob(EntityId $job, int $limit): array
    {
        $q = $this->sql->quote(...);
        return array_column($this->sql->fetch(
            'SELECT DISTINCT ' . $q('student_id') . ' FROM ' . $q(self::TABLE) . ' WHERE ' . $q('job_id') .
            ' = ? AND ' . $q('state') . " = 'unverified' ORDER BY " . $q('student_id'),
            [$job->value],
            $limit,
        ), 'student_id');
    }

    public function lockStudent(EntityId $student): void
    {
        $this->sql->lock('sis_students', $student->value, 'id');
    }

    public function course(EntityId $course): array
    {
        $row = $this->sql->one('sis_courses', ['id' => $course->value]);
        return ['id' => $row['id'], 'code' => $row['code'], 'title' => $row['title']];
    }

    public function term(EntityId $term): array
    {
        $row = $this->sql->one('sis_terms', ['id' => $term->value]);
        return ['id' => $row['id'], 'code' => $row['code'], 'ends_on' => (string) $row['ends_on']];
    }

    public function assignmentBelongs(EntityId $assignment, EntityId $student): bool
    {
        return $this->sql->rows('sis_student_programs', ['id' => $assignment->value,
            'student_id' => $student->value], 1) !== [];
    }

    public function institutionalGpaTotals(EntityId $student): array
    {
        $q = $this->sql->quote(...);
        $row = $this->sql->fetch(
            'SELECT SUM(c.' . $q('attempted_milli') . ') AS ' . $q('gpa_milli') . ', SUM(c.' .
            $q('grade_points_milli') . ') AS ' . $q('points_milli') . ' FROM ' . $q('sis_academic_credits') .
            ' c JOIN ' . $q('sis_grades') . ' g ON g.' . $q('id') . ' = c.' . $q('grade_id') . ' WHERE c.' .
            $q('student_id') . ' = ? AND c.' . $q('credit_type') . " = 'institutional' AND c." . $q('status') .
            " <> 'D' AND g." . $q('counts_gpa') . ' = 1',
            [$student->value],
            1,
        )[0] ?? [];
        return ['gpa_milli' => (int) ($row['gpa_milli'] ?? 0), 'points_milli' => (int) ($row['points_milli'] ?? 0)];
    }

    public function markStandingRecheck(EntityId $student): void
    {
        $this->sql->insert('sis_standing_rechecks', [
            'id' => EntityId::generate()->value,
            'student_id' => $student->value,
            'marked_at' => time(),
        ]);
    }

    private static function select(\Closure $q): string
    {
        return 'SELECT i.*, t.' . $q('code') . ' AS ' . $q('term_code') . ', c.' . $q('code') . ' AS ' .
        $q('course_code') . ', c.' . $q('title') . ' AS ' . $q('course_title') . ', p.' . $q('given_name') .
        ', p.' . $q('family_name') . ', p.' . $q('directory_restricted') . ', d.' . $q('institutional_id') .
        ' FROM ' . $q(self::TABLE) . ' i JOIN ' . $q('sis_terms') . ' t ON t.' . $q('id') . ' = i.' .
        $q('term_id') . ' JOIN ' . $q('sis_courses') . ' c ON c.' . $q('id') . ' = i.' . $q('course_id') .
        ' JOIN ' . $q('sis_students') . ' s ON s.' . $q('id') . ' = i.' . $q('student_id') . ' JOIN ' .
        $q('sis_persons') . ' p ON p.' . $q('id') . ' = s.' . $q('person_id') . ' JOIN ' .
        $q('sis_person_identifiers') . ' d ON d.' . $q('person_id') . ' = p.' . $q('id');
    }
}
