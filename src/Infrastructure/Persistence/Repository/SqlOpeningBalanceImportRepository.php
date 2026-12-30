<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Import\Repository\OpeningBalanceImportRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlOpeningBalanceImportRepository implements OpeningBalanceImportRepository
{
    public const string TABLE = 'sis_opening_balance_imports';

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
                'SELECT ' . $q('id') . ', ' . $q('code') . ' FROM ' . $q('sis_terms') .
                ' WHERE UPPER(' . $q('code') . ') IN (' . self::marks($chunk) . ')',
                $chunk,
                count($chunk) + 1,
            );
            foreach ($rows as $row) {
                $found[strtoupper($row['code'])] = ['id' => $row['id'], 'code' => $row['code']];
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
                ', ' . $q('student_id') . ' FROM ' . $q('sis_student_imports') . ' WHERE ' . $q('source') .
                ' = ? AND ' . $q('external_key') . ' IN (' . self::marks($chunk) . ')',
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
                'SELECT i.' . $q('institutional_id') . ', s.' . $q('id') . ' AS ' . $q('student_id') . ' FROM ' .
                $q('sis_person_identifiers') . ' i JOIN ' . $q('sis_students') . ' s ON s.' . $q('person_id') .
                ' = i.' . $q('person_id') . ' WHERE i.' . $q('institutional_id') . ' IN (' . self::marks($chunk) . ')',
                $chunk,
                count($chunk) + 1,
            );
            foreach ($rows as $row) {
                $found[$row['institutional_id']] = $row['student_id'];
            }
        }
        return $found;
    }

    public function ledgerAccount(string $code): ?array
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT ' . $q('id') . ', ' . $q('code') . ', ' . $q('title') . ', ' . $q('currency') . ', ' . $q('kind') .
            ' FROM ' . $q('sis_ledger_accounts') . ' WHERE UPPER(' . $q('code') . ') = ?',
            [strtoupper($code)],
            2,
        );
        return count($rows) === 1 ? array_map(static fn($v): string => (string) $v, $rows[0]) : null;
    }

    public function bySource(string $source, array $keys): array
    {
        $found = [];
        $q = $this->sql->quote(...);
        foreach (self::chunks($keys) as $chunk) {
            $rows = $this->sql->fetch(
                'SELECT * FROM ' . $q(self::TABLE) . ' WHERE ' . $q('source') . ' = ? AND ' . $q('external_key') .
                ' IN (' . self::marks($chunk) . ')',
                [$source, ...$chunk],
                count($chunk) + 1,
            );
            foreach ($rows as $row) {
                $found[$row['external_key']][] = $row;
            }
        }
        return $found;
    }

    public function positions(array $students): array
    {
        $imported = [];
        $accounts = [];
        $q = $this->sql->quote(...);
        foreach (self::chunks($students) as $chunk) {
            $rows = $this->sql->fetch(
                'SELECT ' . $q('student_id') . ', ' . $q('term_id') . ' FROM ' . $q(self::TABLE) . ' WHERE ' .
                $q('state') . " IN ('unverified', 'verified') AND " . $q('student_id') . ' IN (' .
                self::marks($chunk) . ')',
                $chunk,
                count($chunk) * 100 + 1,
            );
            foreach ($rows as $row) {
                $key = $row['student_id'] . '|' . $row['term_id'];
                $imported[$key] = ($imported[$key] ?? 0) + 1;
            }
            $rows = $this->sql->fetch(
                'SELECT ' . $q('id') . ', ' . $q('student_id') . ', ' . $q('term_id') . ', ' . $q('currency') .
                ' FROM ' . $q('sis_student_accounts') . ' WHERE ' . $q('student_id') . ' IN (' . self::marks($chunk) .
                ')',
                $chunk,
                count($chunk) * 200 + 1,
            );
            foreach ($rows as $row) {
                $accounts[$row['student_id'] . '|' . $row['term_id']] = ['id' => $row['id'],
                    'currency' => $row['currency']];
            }
        }
        return ['imported' => $imported, 'accounts' => $accounts];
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
            throw new ConcurrentModificationException('The imported opening balance changed. Review it again.');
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

    public function account(EntityId $student, EntityId $term): ?array
    {
        $row = $this->sql->rows('sis_student_accounts', ['student_id' => $student->value,
            'term_id' => $term->value], 1)[0] ?? null;
        return $row === null ? null : ['id' => (string) $row['id'], 'currency' => (string) $row['currency']];
    }

    public function balances(EntityId $student): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT a.' . $q('id') . ' AS ' . $q('account_id') . ', a.' . $q('currency') . ', t.' . $q('code') .
            ' AS ' . $q('term_code') . ', b.' . $q('balance_minor') . ' FROM ' . $q('sis_student_accounts') .
            ' a JOIN ' . $q('sis_terms') . ' t ON t.' . $q('id') . ' = a.' . $q('term_id') . ' LEFT JOIN ' .
            $q('sis_account_balances') . ' b ON b.' . $q('id') . ' = a.' . $q('id') . ' WHERE a.' .
            $q('student_id') . ' = ? ORDER BY t.' . $q('starts_on') . ', a.' . $q('id'),
            [$student->value],
            201,
        );
    }

    private static function select(\Closure $q): string
    {
        return 'SELECT i.*, t.' . $q('code') . ' AS ' . $q('term_code') . ', p.' . $q('given_name') .
        ', p.' . $q('family_name') . ', p.' . $q('directory_restricted') . ', d.' . $q('institutional_id') .
        ', l.' . $q('code') . ' AS ' . $q('counterpart_code') .
        ' FROM ' . $q(self::TABLE) . ' i JOIN ' . $q('sis_terms') . ' t ON t.' . $q('id') . ' = i.' .
        $q('term_id') . ' JOIN ' . $q('sis_students') . ' s ON s.' . $q('id') . ' = i.' . $q('student_id') .
        ' JOIN ' . $q('sis_persons') . ' p ON p.' . $q('id') . ' = s.' . $q('person_id') . ' JOIN ' .
        $q('sis_person_identifiers') . ' d ON d.' . $q('person_id') . ' = p.' . $q('id') . ' LEFT JOIN ' .
        $q('sis_ledger_accounts') . ' l ON l.' . $q('id') . ' = i.' . $q('counterpart_id');
    }
}
