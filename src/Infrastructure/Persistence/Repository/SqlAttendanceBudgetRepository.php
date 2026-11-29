<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Aid\Repository\AttendanceBudgetRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlAttendanceBudgetRepository implements AttendanceBudgetRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }
    public function find(EntityId $id): ?array
    {
        return $this->sql->rows('sis_attendance_budgets', ['id' => $id->value], 1)[0] ?? null;
    }
    public function page(string $kind, ?EntityId $account = null, ?EntityId $after = null): array
    {
        if (!in_array($kind, ['preset', 'student'], true) || ($kind === 'student' && $account === null)) {
            throw new \InvalidArgumentException();
        }
        $q = $this->sql->quote(...);
        $where = [$q('kind') . ' = ?'];
        $values = [$kind];
        if ($account !== null && $kind === 'student') {
            $where[] = $q('account_id') . ' = ?';
            $values[] = $account->value;
        }
        if ($account !== null && $kind === 'preset') {
            $scope = $this->account($account);
            $where[] = $q('term_id') . ' = ?';
            $values[] = $scope['term_id'];
            $where[] = $q('currency') . ' = ?';
            $values[] = $scope['currency'];
            $where[] = $q('active') . ' = ?';
            $values[] = 1;
        }
        if ($after !== null) {
            $where[] = $q('id') . ' > ?';
            $values[] = $after->value;
        }
        return $this->sql->fetch('SELECT * FROM ' . $q('sis_attendance_budgets') . ' WHERE ' .
            implode(' AND ', $where) . ' ORDER BY ' . $q('id'), $values, 21);
    }
    public function save(EntityId $id, array $row, int $expected): void
    {
        if ($expected === 0) {
            $this->sql->insert('sis_attendance_budgets', ['id' => $id->value] + $row);
        } elseif (
            $this->sql->update('sis_attendance_budgets', $row, ['id' => $id->value,
            'version' => $expected]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }
    public function term(EntityId $id): array
    {
        return array_intersect_key(
            $this->sql->one('sis_terms', ['id' => $id->value]),
            array_flip(['id', 'code', 'starts_on', 'ends_on'])
        );
    }
    public function lockTerm(EntityId $id): void
    {
        $this->sql->lock('sis_terms', $id->value, 'id');
    }
    public function terms(?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT ' . $q('id') . ', ' . $q('code') . ' FROM ' . $q('sis_terms') .
            ($after === null ? '' : ' WHERE ' . $q('id') . ' > ?') . ' ORDER BY ' . $q('id'),
            $after === null ? [] : [$after->value],
            21
        );
    }
    public function account(EntityId $id): array
    {
        return $this->sql->one('sis_student_accounts', ['id' => $id->value]);
    }
}
