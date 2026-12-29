<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Import\Repository\StudentImportRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlStudentImportRepository implements StudentImportRepository
{
    private const string TABLE = 'sis_student_imports';

    public function __construct(private SqlRecords $sql)
    {
    }

    public function programs(array $codes): array
    {
        $found = [];
        foreach (array_chunk(array_values(array_unique($codes)), 200) as $chunk) {
            $q = $this->sql->quote(...);
            $rows = $this->sql->fetch(
                'SELECT ' . $q('id') . ', ' . $q('code') . ', ' . $q('title') . ' FROM ' . $q('sis_programs') .
                ' WHERE UPPER(' . $q('code') . ') IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')',
                $chunk,
                count($chunk) * 2 + 1,
            );
            foreach ($rows as $row) {
                $found[strtoupper($row['code'])][] = [
                    'id' => $row['id'],
                    'code' => $row['code'],
                    'title' => $row['title'],
                ];
            }
        }
        return $found;
    }

    public function terms(array $codes): array
    {
        $found = [];
        foreach (array_chunk(array_values(array_unique($codes)), 200) as $chunk) {
            $q = $this->sql->quote(...);
            $rows = $this->sql->fetch(
                'SELECT ' . $q('id') . ', ' . $q('code') . ' FROM ' . $q('sis_terms') . ' WHERE UPPER(' . $q('code') .
                ') IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')',
                $chunk,
                count($chunk) + 1,
            );
            foreach ($rows as $row) {
                $found[strtoupper($row['code'])] = ['id' => $row['id'], 'code' => $row['code']];
            }
        }
        return $found;
    }

    public function peopleByEmail(#[\SensitiveParameter] array $emails): array
    {
        $found = [];
        $q = $this->sql->quote(...);
        foreach (array_chunk(array_values(array_unique($emails)), 200) as $chunk) {
            $rows = $this->sql->fetch(
                'SELECT LOWER(u.' . $q('email') . ') AS ' . $q('email') . ', p.' . $q('id') . ' AS ' . $q('person_id') .
                ', p.' . $q('given_name') . ', p.' . $q('family_name') . ', i.' . $q('institutional_id') . ', s.' .
                $q('id') . ' AS ' . $q('student_id') . ' FROM ' . $q('users') . ' u JOIN ' . $q('sis_persons') .
                ' p ON p.' . $q('owner_user_id') . ' = u.' . $q('user_id') . ' JOIN ' . $q('sis_person_identifiers') .
                ' i ON i.' . $q('person_id') . ' = p.' . $q('id') . ' LEFT JOIN ' . $q('sis_students') . ' s ON s.' .
                $q('person_id') . ' = p.' . $q('id') . ' WHERE LOWER(u.' . $q('email') . ') IN (' .
                implode(',', array_fill(0, count($chunk), '?')) . ')',
                $chunk,
                count($chunk) * 2 + 1,
            );
            foreach ($rows as $row) {
                $found[$row['email']] = array_diff_key($row, ['email' => true]);
            }
        }
        return $found;
    }

    public function person(EntityId $person): ?array
    {
        $q = $this->sql->quote(...);
        $row = $this->sql->fetch(
            'SELECT p.' . $q('id') . ' AS ' . $q('person_id') . ', p.' . $q('given_name') . ', p.' .
            $q('family_name') . ', i.' . $q('institutional_id') . ', u.' . $q('email') . ', s.' . $q('id') . ' AS ' .
            $q('student_id') . ' FROM ' . $q('sis_persons') . ' p JOIN ' . $q('sis_person_identifiers') . ' i ON i.' .
            $q('person_id') . ' = p.' . $q('id') . ' LEFT JOIN ' . $q('users') . ' u ON u.' . $q('user_id') .
            ' = p.' . $q('owner_user_id') . ' LEFT JOIN ' . $q('sis_students') . ' s ON s.' . $q('person_id') .
            ' = p.' . $q('id') . ' WHERE p.' . $q('id') . ' = ?',
            [$person->value],
            1,
        )[0] ?? null;
        if ($row !== null && $row['email'] !== null) {
            $row['email'] = strtolower($row['email']);
        }
        return $row;
    }

    public function bySource(string $source, array $externalIds): array
    {
        $found = [];
        $q = $this->sql->quote(...);
        foreach (array_chunk(array_values(array_unique(array_map('mb_strtolower', $externalIds))), 200) as $chunk) {
            $rows = $this->sql->fetch(
                'SELECT i.*, g.' . $q('code') . ' AS ' . $q('program_code') . ', t.' . $q('code') . ' AS ' .
                $q('start_term_code') . ', e.' . $q('code') . ' AS ' . $q('end_term_code') . ' FROM ' .
                $q(self::TABLE) . ' i JOIN ' . $q('sis_programs') . ' g ON g.' . $q('id') . ' = i.' .
                $q('program_id') . ' JOIN ' . $q('sis_terms') . ' t ON t.' . $q('id') . ' = i.' .
                $q('start_term_id') . ' LEFT JOIN ' . $q('sis_terms') . ' e ON e.' . $q('id') . ' = i.' .
                $q('end_term_id') . ' WHERE i.' . $q('source') . ' = ? AND i.' . $q('external_key') .
                ' IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')',
                [$source, ...$chunk],
                count($chunk) + 1,
            );
            foreach ($rows as $row) {
                $found[$row['external_key']][] = $row;
            }
        }
        return $found;
    }

    public function openForPeople(array $people): array
    {
        $found = [];
        $q = $this->sql->quote(...);
        foreach (array_chunk(array_values(array_unique($people)), 200) as $chunk) {
            $rows = $this->sql->fetch(
                'SELECT * FROM ' . $q(self::TABLE) . ' WHERE ' . $q('state') . " IN ('unverified', 'verified') AND " .
                $q('person_id') . ' IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')',
                $chunk,
                count($chunk) * 4 + 1,
            );
            foreach ($rows as $row) {
                $found[$row['person_id']][] = $row;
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
            throw new ConcurrentModificationException('The imported student record changed. Review it again.');
        }
    }

    public function page(string $state, ?EntityId $job, ?EntityId $after, int $limit): array
    {
        $q = $this->sql->quote(...);
        $where = ['i.' . $q('state') . ' = ?'];
        $parameters = [$state];
        if ($job !== null) {
            $where[] = 'i.' . $q('job_id') . ' = ?';
            $parameters[] = $job->value;
        }
        if ($after !== null) {
            $where[] = 'i.' . $q('id') . ' > ?';
            $parameters[] = $after->value;
        }
        return $this->sql->fetch(
            'SELECT i.*, p.' . $q('given_name') . ', p.' . $q('family_name') . ', p.' . $q('directory_restricted') .
            ', d.' . $q('institutional_id') . ', g.' . $q('code') . ' AS ' . $q('program_code') . ', g.' .
            $q('title') . ' AS ' . $q('program_title') . ', t.' . $q('code') . ' AS ' . $q('start_term_code') .
            ', e.' . $q('code') . ' AS ' . $q('end_term_code') . ' FROM ' . $q(self::TABLE) . ' i JOIN ' .
            $q('sis_persons') . ' p ON p.' . $q('id') . ' = i.' . $q('person_id') . ' JOIN ' .
            $q('sis_person_identifiers') . ' d ON d.' . $q('person_id') . ' = p.' . $q('id') . ' JOIN ' .
            $q('sis_programs') . ' g ON g.' . $q('id') . ' = i.' . $q('program_id') . ' JOIN ' . $q('sis_terms') .
            ' t ON t.' . $q('id') . ' = i.' . $q('start_term_id') . ' LEFT JOIN ' . $q('sis_terms') . ' e ON e.' .
            $q('id') . ' = i.' . $q('end_term_id') . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY i.' .
            $q('id'),
            $parameters,
            $limit,
        );
    }

    public function unverifiedInJob(EntityId $job, int $limit): array
    {
        $q = $this->sql->quote(...);
        return array_column($this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q(self::TABLE) . ' WHERE ' . $q('job_id') . ' = ? AND ' .
            $q('state') . " = 'unverified' ORDER BY " . $q('id'),
            [$job->value],
            $limit,
        ), 'id');
    }

    public function createStudent(
        EntityId $student,
        EntityId $assignment,
        EntityId $person,
        EntityId $program,
        EntityId $term,
        bool $active,
        string $programStatus,
    ): void {
        $this->sql->insert('sis_students', [
            'id' => $student->value,
            'person_id' => $person->value,
            'entry_term_id' => $term->value,
            'active' => $active ? 1 : 0,
            'primary_program_id' => $program->value,
        ]);
        $this->sql->insert('sis_student_programs', [
            'id' => $assignment->value,
            'student_id' => $student->value,
            'program_id' => $program->value,
            'entry_term_id' => $term->value,
            'status' => $programStatus,
        ]);
    }

    public function studentForPerson(EntityId $person): ?string
    {
        return $this->sql->rows('sis_students', ['person_id' => $person->value], 1)[0]['id'] ?? null;
    }
}
