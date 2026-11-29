<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Repository\TranscriptDesignRepository;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlTranscriptDesignRepository implements TranscriptDesignRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function find(EntityId $id): ?array
    {
        return $this->sql->rows(
            "sis_transcript_designs",
            ["id" => $id->value],
            1,
        )[0] ?? null;
    }

    public function byCode(string $code): ?array
    {
        return $this->sql->rows(
            "sis_transcript_designs",
            ["code" => $code],
            1,
        )[0] ?? null;
    }

    public function page(?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            "SELECT * FROM " .
                $q("sis_transcript_designs") .
                ($after === null ? "" : " WHERE " . $q("id") . " > ?") .
                " ORDER BY " .
                $q("id"),
            $after === null ? [] : [$after->value],
            21,
        );
    }

    public function active(): array
    {
        return $this->sql->rows("sis_transcript_designs", ["active" => 1], 65);
    }

    public function save(EntityId $id, array $data, int $expected): void
    {
        if ($expected === 0) {
            $this->sql->insert(
                "sis_transcript_designs",
                ["id" => $id->value] + $data,
            );
        } elseif (
            $this->sql->update("sis_transcript_designs", $data, [
                "id" => $id->value,
                "version" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }
}
