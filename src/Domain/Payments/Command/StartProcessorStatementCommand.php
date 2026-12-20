<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Queues a working statement for a processor payout. */
final readonly class StartProcessorStatementCommand implements Command
{
    public function __construct(
        public EntityId $connection,
        public string $payout,
    ) {
    }
}
