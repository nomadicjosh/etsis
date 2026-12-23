<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Withdraw a published public event. */
final readonly class WithdrawPublicEventCommand implements Command
{
    public function __construct(
        public EntityId $booking,
        public int $version,
    ) {
    }
}
