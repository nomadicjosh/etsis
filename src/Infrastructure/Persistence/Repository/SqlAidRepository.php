<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Aid\Repository\AidRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlAidRepository implements AidRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }

    private function table(string $kind): string
    {
        return match ($kind) {
            "funds" => "sis_aid_funds",
            "packages" => "sis_aid_packages",
        };
    }

    public function find(string $kind, EntityId $id): ?array
    {
        return $this->sql->current($this->table($kind), $id->value);
    }

    public function account(EntityId $id): ?array
    {
        return $this->sql->current("sis_student_accounts", $id->value);
    }
    public function termCode(EntityId $id): string
    {
        return $this->sql->one("sis_terms", ["id" => $id->value])["code"];
    }

    public function page(
        string $kind,
        ?EntityId $account = null,
        ?EntityId $after = null,
    ): array {
        $q = $this->sql->quote(...);
        $where = [];
        $values = [];
        if ($account !== null) {
            if ($kind !== "packages") {
                throw new \InvalidArgumentException();
            }
            $where[] = $q("account_id") . " = ?";
            $values[] = $account->value;
        }
        if ($after !== null) {
            $where[] = $q("id") . " > ?";
            $values[] = $after->value;
        }
        return $this->sql->fetch(
            "SELECT * FROM " .
                $q($this->table($kind)) .
                ($where === [] ? "" : " WHERE " . implode(" AND ", $where)) .
                " ORDER BY " .
                $q("id"),
            $values,
            21,
        );
    }

    public function offeredPackages(EntityId $student, int $limit): array
    {
        $q = $this->sql->quote(...);
        return array_map(
            static fn(array $row): array => ['id' => (string) $row['id'], 'account_id' => (string) $row['account_id']],
            $this->sql->fetch(
                'SELECT ' . $q('id') . ', ' . $q('account_id') . ' FROM ' . $q('sis_aid_packages') . ' WHERE '
                . $q('student_id') . ' = ? AND ' . $q('status') . ' = ? ORDER BY ' . $q('id') . ' DESC',
                [$student->value, 'offered'],
                max(1, min(20, $limit)),
            ),
        );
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

    public function chart(string $currency, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            "SELECT * FROM " .
                $q("sis_ledger_accounts") .
                " WHERE " .
                $q("currency") .
                " = ? AND " .
                $q("kind") .
                " = ?" .
                ($after === null ? "" : " AND " . $q("id") . " > ?") .
                " ORDER BY " .
                $q("id"),
            $after === null
                ? [$currency, "liability"]
                : [$currency, "liability", $after->value],
            21,
        );
    }
}
