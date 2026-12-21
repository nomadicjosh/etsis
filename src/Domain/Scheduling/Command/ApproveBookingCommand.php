<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Approve a requested booking. */
final readonly class ApproveBookingCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
    ) {
    }
}
