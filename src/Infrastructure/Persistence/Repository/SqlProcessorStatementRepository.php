<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Payments\Repository\ProcessorStatementRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlProcessorStatementRepository implements ProcessorStatementRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function find(EntityId $id): ?array
    {
        return $this->sql->current("sis_processor_statements", $id->value);
    }

    public function page(EntityId $owner, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            "SELECT * FROM " .
                $q("sis_processor_statements") .
                " WHERE " .
                $q("owner_user_id") .
                " = ?" .
                ($after === null ? "" : " AND " . $q("id") . " > ?") .
                " ORDER BY " .
                $q("id"),
            $after === null ? [$owner->value] : [$owner->value, $after->value],
            21,
        );
    }

    public function save(EntityId $id, array $data, int $expected): void
    {
        if ($expected === 0) {
            $this->sql->insert(
                "sis_processor_statements",
                ["id" => $id->value] + $data,
            );
        } elseif (
            $this->sql->update("sis_processor_statements", $data, [
                "id" => $id->value,
                "version" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }

    public function delete(EntityId $id, int $expected): void
    {
        $q = $this->sql->quote(...);
        if (
            $this->sql->execute(
                "DELETE FROM " .
                    $q("sis_processor_statements") .
                    " WHERE " .
                    $q("id") .
                    " = ? AND " .
                    $q("version") .
                    " = ?",
                [$id->value, $expected],
            ) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }
}
