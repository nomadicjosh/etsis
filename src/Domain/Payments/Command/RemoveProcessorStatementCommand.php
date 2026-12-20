<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Removes a working processor statement. */
final readonly class RemoveProcessorStatementCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
    ) {
    }
}
