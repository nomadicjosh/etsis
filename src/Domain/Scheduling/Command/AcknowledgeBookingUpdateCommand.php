<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Acknowledge one of the signed-in owner's booking updates at the notice version the owner reviewed. */
final readonly class AcknowledgeBookingUpdateCommand implements Command
{
    public function __construct(
        public EntityId $booking,
        public int $noticeVersion,
    ) {
    }
}
