<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use DateTimeImmutable;
use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Move one meeting of a booking to a reviewed room or time. */
final readonly class ReplaceBookingOccurrenceCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $occurrence,
        public EntityId $replacement,
        public ?EntityId $room,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public int $version,
        public string $revision,
    ) {
    }
}
