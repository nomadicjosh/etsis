<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Aid\Repository\FederalExchangeRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlFederalExchangeRepository implements FederalExchangeRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function find(EntityId $id): ?array
    {
        return $this->sql->rows(
            "sis_federal_exchanges",
            ["id" => $id->value],
            1,
        )[0] ?? null;
    }

    public function documentExists(string $documentId): bool
    {
        return $this->sql->rows(
            "sis_federal_exchanges",
            ["document_id" => $documentId],
            1,
        ) !== [];
    }

    public function page(?int $year, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q('sis_federal_exchanges') . ' WHERE 1 = 1' .
            ($year === null ? '' : ' AND ' . $q('year') . ' = ?') .
            ($after === null ? '' : ' AND ' . $q('id') . ' > ?') . ' ORDER BY ' . $q('id'),
            [...($year === null ? [] : [$year]), ...($after === null ? [] : [$after->value])],
            11
        );
    }

    public function save(EntityId $id, array $row, int $expected): void
    {
        if ($expected === 0) {
            if ($this->documentExists($row["document_id"])) {
                throw new ConcurrentModificationException();
            }
            $this->sql->insert(
                "sis_federal_exchanges",
                ["id" => $id->value] + $row,
            );
        } elseif (
            $this->sql->update("sis_federal_exchanges", $row, [
                "id" => $id->value,
                "version" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }
}
