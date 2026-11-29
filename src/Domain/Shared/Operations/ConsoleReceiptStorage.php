<?php

declare(strict_types=1);

namespace Domain\Shared\Operations;

use Domain\Shared\ValueObject\EntityId;

/** Private operational receipts; never an academic journal or a command-output archive. */
interface ConsoleReceiptStorage
{
    public function exclusively(callable $work): mixed;
    public function find(EntityId $id): ?array;
    public function save(array $receipt): void;
    public function page(EntityId $actor, ?EntityId $after = null): array;
}
