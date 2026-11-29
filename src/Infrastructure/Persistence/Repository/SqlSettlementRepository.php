<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Payments\Repository\SettlementRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlSettlementRepository implements SettlementRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function find(EntityId $id): ?array
    {
        return $this->sql->rows(
            "sis_processor_settlements",
            ["id" => $id->value],
            1,
        )[0] ?? null;
    }

    public function journal(EntityId $id): ?array
    {
        return $this->sql->rows('sis_journals', ['id' => $id->value], 1)[0] ?? null;
    }

    public function journals(string $currency, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q('sis_journals') . ' WHERE ' . $q('currency') . ' = ?' .
            ($after === null ? '' : ' AND ' . $q('id') . ' > ?') . ' ORDER BY ' . $q('id'),
            $after === null ? [$currency] : [$currency, $after->value],
            21
        );
    }

    public function page(?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            "SELECT * FROM " .
                $q("sis_processor_settlements") .
                ($after === null ? "" : " WHERE " . $q("id") . " > ?") .
                " ORDER BY " .
                $q("id"),
            $after === null ? [] : [$after->value],
            21,
        );
    }

    public function save(EntityId $id, array $data, int $expected): void
    {
        if ($expected === 0) {
            $this->sql->insert(
                "sis_processor_settlements",
                ["id" => $id->value] + $data,
            );
        } elseif (
            $this->sql->update("sis_processor_settlements", $data, [
                "id" => $id->value,
                "version" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }

    public function accounts(
        string $currency,
        string $kind,
        ?EntityId $after = null,
    ): array {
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
                ? [$currency, $kind]
                : [$currency, $kind, $after->value],
            21,
        );
    }
}
