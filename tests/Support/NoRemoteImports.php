<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Import\Service\PreparedImportBatchProcessor;
use Domain\Shared\ValueObject\EntityId;

/** Local-import fixtures explicitly forbid remote preparation. */
final class NoRemoteImports implements PreparedImportBatchProcessor
{
    public function supports(string $target): bool
    {
        return false;
    }
    public function verifyPrepared(
        array $request,
        EntityId $actor,
        array $result,
    ): void {
        throw new \LogicException();
    }
    public function authorize(EntityId $actor, string $target): void
    {
        throw new \LogicException();
    }
    public function prepare(
        string $target,
        array $request,
        EntityId $actor,
    ): ?array {
        throw new \LogicException();
    }
    public function applyPrepared(
        string $target,
        array $request,
        array $expected,
        EntityId $actor,
        array $prepared,
    ): array {
        throw new \LogicException();
    }
    public function execute(
        string $target,
        array $request,
        array $expected,
        int $offset,
        int $limit,
        EntityId $actor,
    ): array {
        throw new \LogicException();
    }
}
