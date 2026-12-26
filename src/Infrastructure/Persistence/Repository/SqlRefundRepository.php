<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Repository\RefundRepository;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlRefundRepository implements RefundRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }
    private function table(string $kind): string
    {
        if (!in_array($kind, ["policies", "assignments", "cases"], true)) {
            throw new \InvalidArgumentException();
        }
        return "sis_tuition_refund_" . $kind;
    }
    public function find(string $kind, EntityId $id): ?array
    {
        return $this->sql->rows(
            $this->table($kind),
            ["id" => $id->value],
            1,
        )[0] ?? null;
    }
    public function save(
        string $kind,
        EntityId $id,
        array $data,
        int $expected,
    ): void {
        if ($expected === 0) {
            $this->sql->insert(
                $this->table($kind),
                ["id" => $id->value] + $data,
            );
        } elseif (
            $this->sql->update($this->table($kind), $data, [
                "id" => $id->value,
                "version" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }
    public function page(
        string $kind,
        ?EntityId $after = null,
        ?EntityId $bill = null,
    ): array {
        $q = $this->sql->quote(...);
        $where = [];
        $params = [];
        if ($after !== null) {
            $where[] = $q("id") . " > ?";
            $params[] = $after->value;
        }
        if ($kind === "cases" && $bill === null) {
            $where[] = $q("status") . " = ?";
            $params[] = "pending";
        }
        if ($bill !== null) {
            $where[] = $q("bill_id") . " = ?";
            $params[] = $bill->value;
        }
        return $this->sql->fetch(
            "SELECT * FROM " .
                $q($this->table($kind)) .
                ($where === [] ? "" : " WHERE " . implode(" AND ", $where)) .
                " ORDER BY " .
                $q("id"),
            $params,
            21,
        );
    }
    public function pendingForStudents(array $students): array
    {
        if ($students === []) {
            return [];
        }
        $q = $this->sql->quote(...);
        $marks = implode(', ', array_fill(0, count($students), '?'));
        return $this->sql->fetch(
            'SELECT c.' . $q('id') . ', c.' . $q('bill_id') . ', c.' . $q('status') . ', b.' . $q('student_id')
            . ' FROM ' . $q($this->table('cases')) . ' c JOIN ' . $q('sis_tuition_bills') . ' b ON b.' . $q('id')
            . ' = c.' . $q('bill_id') . ' WHERE c.' . $q('status') . ' = ? AND b.' . $q('student_id')
            . ' IN (' . $marks . ') ORDER BY c.' . $q('id'),
            ['pending', ...array_map(static fn(EntityId $id): string => $id->value, $students)],
            21,
        );
    }
    public function case(EntityId $id, EntityId $bill, array $data): void
    {
        $row = $this->find("cases", $id);
        if ($row === null) {
            $this->sql->insert(
                $this->table("cases"),
                ["id" => $id->value, "bill_id" => $bill->value] + $data,
            );
        } elseif (
            $row["bill_id"] !== $bill->value ||
            $this->sql->update($this->table("cases"), $data, [
                "id" => $id->value,
                "source_hash" => $row["source_hash"],
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }
}
