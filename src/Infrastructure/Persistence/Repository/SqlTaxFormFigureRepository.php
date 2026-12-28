<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Communications\Service\MessageCipher;
use Domain\Finance\Repository\TaxFormFigureRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Throwable;

final readonly class SqlTaxFormFigureRepository implements TaxFormFigureRepository
{
    private const string FILER = '00000000000000000000000001';

    public function __construct(private SqlRecords $sql, private MessageCipher $cipher)
    {
    }

    private function q(string $name): string
    {
        return $this->sql->quote($name);
    }

    /** @param list<string> $values */
    private function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }

    private function people(): string
    {
        $q = $this->q(...);
        return 'SELECT s.' . $q('id') . ' AS student_id, p.' . $q('id') . ' AS person_id, p.'
        . $q('owner_user_id') . ' AS owner_user_id, i.' . $q('institutional_id') . ' AS institutional_id, p.'
        . $q('given_name') . ' AS given_name, p.' . $q('family_name') . ' AS family_name FROM '
        . $q('sis_students') . ' s JOIN ' . $q('sis_persons') . ' p ON p.' . $q('id') . ' = s.' . $q('person_id')
        . ' JOIN ' . $q('sis_person_identifiers') . ' i ON i.' . $q('person_id') . ' = p.' . $q('id');
    }

    public function candidates(string $from, string $to, ?EntityId $after, int $limit): array
    {
        $q = $this->q(...);
        $query = 'SELECT DISTINCT a.' . $q('student_id') . ' AS ' . $q('student_id') . ' FROM '
        . $q('sis_account_entries') . ' e JOIN ' . $q('sis_student_accounts') . ' a ON a.' . $q('id')
        . ' = e.' . $q('account_id') . ' WHERE ((e.' . $q('recorded_at') . ' >= ? AND e.' . $q('recorded_at')
        . ' < ?) OR (e.' . $q('reversed_at') . ' >= ? AND e.' . $q('reversed_at') . ' < ?))';
        $params = [$from, $to, $from, $to];
        if ($after !== null) {
            $query .= ' AND a.' . $q('student_id') . ' > ?';
            $params[] = $after->value;
        }
        $query .= ' ORDER BY a.' . $q('student_id') . ' ASC';
        $ids = array_column($this->sql->fetch($query, $params, $limit), 'student_id');
        if ($ids === []) {
            return [];
        }
        $rows = $this->sql->fetch(
            $this->people() . ' WHERE s.' . $q('id') . ' IN (' . $this->marks($ids) . ') ORDER BY s.' . $q('id'),
            $ids,
        );
        if (count($rows) !== count($ids)) {
            throw new CorruptHistoryException();
        }
        return array_map($this->person(...), $rows);
    }

    public function student(EntityId $student): ?array
    {
        $row = $this->sql->fetch($this->people() . ' WHERE s.' . $this->q('id') . ' = ?', [$student->value], 1)[0]
        ?? null;
        return $row === null ? null : $this->person($row);
    }

    /** @return array{student_id:string,person_id:string,owner_user_id:?string,institutional_id:string,
     *     given_name:string,family_name:string} */
    private function person(array $row): array
    {
        return ['student_id' => (string) $row['student_id'], 'person_id' => (string) $row['person_id'],
            'owner_user_id' => $row['owner_user_id'] === null ? null : (string) $row['owner_user_id'],
            'institutional_id' => (string) $row['institutional_id'], 'given_name' => (string) $row['given_name'],
            'family_name' => (string) $row['family_name']];
    }

    public function postings(array $students, string $before): array
    {
        if ($students === []) {
            return [];
        }
        $q = $this->q(...);
        $columns = ['operation_id', 'account_id', 'type', 'amount_minor', 'currency', 'recorded_at', 'reversed',
            'reversed_at', 'payment_method', 'charge_source', 'corrects_operation_id', 'source_operation_id'];
        $statement = 'SELECT ' . implode(', ', array_map(static fn(string $c): string => 'e.' . $q($c), $columns))
        . ', a.' . $q('student_id') . ' AS student_id, t.' . $q('code') . ' AS term_code, t.'
        . $q('starts_on') . ' AS term_starts_on FROM ' . $q('sis_account_entries') . ' e JOIN '
        . $q('sis_student_accounts') . ' a ON a.' . $q('id') . ' = e.' . $q('account_id') . ' JOIN '
        . $q('sis_terms') . ' t ON t.' . $q('id') . ' = a.' . $q('term_id') . ' WHERE a.' . $q('student_id')
        . ' IN (' . $this->marks($students) . ') AND e.' . $q('recorded_at') . ' < ? ORDER BY e.'
        . $q('recorded_at') . ', e.' . $q('id');
        $rows = [];
        do {
            $page = $this->sql->fetchPage($statement, [...$students, $before], 1000, count($rows));
            array_push($rows, ...$page);
            if (count($rows) > self::MAX_POSTINGS) {
                throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
            }
        } while (count($page) === 1000);
        $grouped = array_fill_keys($students, []);
        foreach ($rows as $row) {
            $row['term_starts_on'] = substr((string) $row['term_starts_on'], 0, 10);
            $grouped[(string) $row['student_id']][] = $row;
        }
        return $grouped;
    }

    public function classifications(array $students): array
    {
        if ($students === []) {
            return [];
        }
        $q = $this->q(...);
        $rows = $this->sql->fetch(
            'SELECT c.' . $q('account_id') . ' AS account_id, c.' . $q('operation_id') . ' AS operation_id, c.'
            . $q('sequence') . ' AS sequence, c.' . $q('qualified') . ' AS qualified FROM '
            . $q('sis_tax_charge_classifications') . ' c JOIN ' . $q('sis_student_accounts') . ' a ON a.' . $q('id')
            . ' = c.' . $q('account_id') . ' WHERE a.' . $q('student_id') . ' IN (' . $this->marks($students)
            . ') ORDER BY c.' . $q('sequence'),
            $students,
        );
        $latest = [];
        foreach ($rows as $row) {
            $latest[$row['account_id'] . ':' . $row['operation_id']] = (int) $row['qualified'] === 1;
        }
        return $latest;
    }

    public function adjustments(array $students, int $year): array
    {
        if ($students === []) {
            return [];
        }
        $q = $this->q(...);
        $rows = $this->sql->fetch(
            'SELECT * FROM ' . $q('sis_tax_form_adjustments') . ' WHERE ' . $q('tax_year') . ' = ? AND '
            . $q('student_id') . ' IN (' . $this->marks($students) . ') ORDER BY ' . $q('sequence'),
            [$year, ...$students],
        );
        $latest = [];
        foreach ($rows as $row) {
            $latest[(string) $row['student_id']] = $this->adjustment($row);
        }
        return $latest;
    }

    /** @return array{sequence:int,exclusion:?string,half_time:?bool,graduate:?bool} */
    private function adjustment(array $row): array
    {
        $flag = static fn(mixed $value): ?bool => $value === null ? null : (int) $value === 1;
        return ['sequence' => (int) $row['sequence'],
            'exclusion' => $row['exclusion'] === null ? null : (string) $row['exclusion'],
            'half_time' => $flag($row['half_time']), 'graduate' => $flag($row['graduate'])];
    }

    public function halfTime(array $students, int $year, array $bands): array
    {
        if ($students === [] || $bands === []) {
            return [];
        }
        $q = $this->q(...);
        return array_values(array_unique(array_map('strval', array_column($this->sql->fetch(
            'SELECT DISTINCT d.' . $q('student_id') . ' AS student_id FROM ' . $q('sis_load_determinations')
            . ' d JOIN ' . $q('sis_terms') . ' t ON t.' . $q('id') . ' = d.' . $q('term_id') . ' WHERE d.'
            . $q('student_id') . ' IN (' . $this->marks($students) . ') AND t.' . $q('starts_on')
            . ' >= ? AND t.' . $q('starts_on') . ' <= ? AND d.' . $q('classification_code') . ' IN ('
            . $this->marks($bands) . ')',
            [...$students, sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year), ...$bands],
        ), 'student_id'))));
    }

    public function graduate(array $students, int $year, array $levels): array
    {
        if ($students === [] || $levels === []) {
            return [];
        }
        $q = $this->q(...);
        return array_values(array_unique(array_map('strval', array_column($this->sql->fetch(
            'SELECT DISTINCT sp.' . $q('student_id') . ' AS student_id FROM ' . $q('sis_student_programs')
            . ' sp JOIN ' . $q('sis_terms') . ' t ON t.' . $q('id') . ' = sp.' . $q('entry_term_id') . ' JOIN '
            . $q('sis_program_details') . ' d ON d.' . $q('id') . ' = sp.' . $q('program_id') . ' JOIN '
            . $q('sis_catalog_classifications') . ' c ON c.' . $q('id') . ' = d.' . $q('academic_level_id')
            . ' WHERE sp.' . $q('student_id') . ' IN (' . $this->marks($students) . ') AND t.' . $q('starts_on')
            . ' <= ? AND c.' . $q('code') . ' IN (' . $this->marks($levels) . ')',
            [...$students, sprintf('%04d-12-31', $year), ...$levels],
        ), 'student_id'))));
    }

    public function posting(EntityId $account, EntityId $operation): ?array
    {
        $q = $this->q(...);
        $row = $this->sql->fetch(
            'SELECT a.' . $q('student_id') . ' AS student_id, e.' . $q('type') . ' AS type, e.' . $q('charge_source')
            . ' AS charge_source FROM ' . $q('sis_account_entries') . ' e JOIN ' . $q('sis_student_accounts')
            . ' a ON a.' . $q('id') . ' = e.' . $q('account_id') . ' WHERE e.' . $q('account_id') . ' = ? AND e.'
            . $q('operation_id') . ' = ?',
            [$account->value, $operation->value],
            1,
        )[0] ?? null;
        return $row === null ? null : ['student_id' => (string) $row['student_id'], 'type' => (string) $row['type'],
            'charge_source' => $row['charge_source'] === null ? null : (string) $row['charge_source']];
    }

    public function classification(EntityId $account, EntityId $operation): array
    {
        $q = $this->q(...);
        $row = $this->sql->fetch(
            'SELECT ' . $q('sequence') . ', ' . $q('qualified') . ' FROM ' . $q('sis_tax_charge_classifications')
            . ' WHERE ' . $q('account_id') . ' = ? AND ' . $q('operation_id') . ' = ? ORDER BY ' . $q('sequence')
            . ' DESC',
            [$account->value, $operation->value],
            1,
        )[0] ?? null;
        return $row === null ? ['sequence' => 0, 'qualified' => null]
        : ['sequence' => (int) $row['sequence'], 'qualified' => (int) $row['qualified'] === 1];
    }

    public function classify(
        EntityId $account,
        EntityId $operation,
        int $sequence,
        bool $qualified,
        EntityId $actor,
        string $at,
        #[\SensitiveParameter] string $reason,
    ): bool {
        if ($this->classification($account, $operation)['sequence'] !== $sequence - 1) {
            return false;
        }
        $this->insert('sis_tax_charge_classifications', [
            'id' => EntityId::generate()->value, 'account_id' => $account->value,
            'operation_id' => $operation->value, 'sequence' => $sequence, 'qualified' => $qualified ? 1 : 0,
            'actor_id' => $actor->value, 'recorded_at' => $at, 'sealed_reason' => $this->cipher->seal($reason),
        ]);
        return true;
    }

    public function adjust(
        EntityId $student,
        int $year,
        int $sequence,
        ?string $exclusion,
        ?bool $halfTime,
        ?bool $graduate,
        EntityId $actor,
        string $at,
        #[\SensitiveParameter] string $reason,
    ): bool {
        $current = $this->adjustments([$student->value], $year)[$student->value]['sequence'] ?? 0;
        if ($current !== $sequence - 1) {
            return false;
        }
        $flag = static fn(?bool $value): ?int => $value === null ? null : ($value ? 1 : 0);
        $this->insert('sis_tax_form_adjustments', [
            'id' => EntityId::generate()->value, 'student_id' => $student->value, 'tax_year' => $year,
            'sequence' => $sequence, 'exclusion' => $exclusion, 'half_time' => $flag($halfTime),
            'graduate' => $flag($graduate), 'actor_id' => $actor->value, 'recorded_at' => $at,
            'sealed_reason' => $this->cipher->seal($reason),
        ]);
        return true;
    }

    /** A competing writer that took the same sequence first makes this one a conflict. */
    private function insert(string $table, array $row): void
    {
        try {
            $this->sql->insert($table, $row);
        } catch (Throwable) {
            throw new ConcurrentModificationException();
        }
    }

    public function filer(): array
    {
        $row = $this->sql->rows('sis_tax_filer', ['id' => self::FILER], 1)[0] ?? null;
        if ($row === null) {
            return ['version' => 0, 'data' => [], 'updated_at' => null];
        }
        try {
            $data = json_decode($this->cipher->open((string) $row['sealed_data']), true, 8, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new CorruptHistoryException();
        }
        if (!is_array($data)) {
            throw new CorruptHistoryException();
        }
        return ['version' => (int) $row['version'], 'data' => $data, 'updated_at' => (string) $row['updated_at']];
    }

    public function saveFiler(#[\SensitiveParameter] array $data, int $version, EntityId $actor, string $at): bool
    {
        $sealed = $this->cipher->seal(json_encode($data, JSON_THROW_ON_ERROR));
        $values = ['version' => $version + 1, 'sealed_data' => $sealed, 'updated_by' => $actor->value,
            'updated_at' => $at];
        if ($version === 0) {
            if ($this->sql->rows('sis_tax_filer', ['id' => self::FILER], 1) !== []) {
                return false;
            }
            $this->insert('sis_tax_filer', ['id' => self::FILER] + $values);
            return true;
        }
        return $this->sql->update('sis_tax_filer', $values, ['id' => self::FILER, 'version' => $version]) === 1;
    }

    public function recordExport(
        int $year,
        int $forms,
        EntityId $actor,
        string $at,
        #[\SensitiveParameter] string $reason,
    ): void {
        $this->sql->insert('sis_tax_form_exports', ['id' => EntityId::generate()->value, 'tax_year' => $year,
            'form_count' => $forms, 'actor_id' => $actor->value, 'recorded_at' => $at,
            'sealed_reason' => $this->cipher->seal($reason)]);
    }
}
