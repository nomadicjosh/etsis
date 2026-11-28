<?php

declare(strict_types=1);

namespace Domain\Import\Service;

use Domain\Shared\ValueObject\EntityId;

/** Remote preparation runs outside database locks; apply must fence its result inside the job transaction. */
interface PreparedImportBatchProcessor extends ImportBatchProcessor
{
    public function supports(string $target): bool;
    public function prepare(
        string $target,
        array $request,
        EntityId $actor,
    ): ?array;
    /** @return array{complete:bool,counts:array{imported:int,linked:int,skipped:int,omitted:int}} */
    public function applyPrepared(
        string $target,
        array $request,
        array $expected,
        EntityId $actor,
        array $prepared,
    ): array;
    public function verifyPrepared(
        array $request,
        EntityId $actor,
        array $result,
    ): void;
}
