<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Request a booking for the given meeting times. */
final readonly class RequestBookingCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public ?EntityId $room,
        public string $title,
        public array $slots,
        public ?EntityId $category,
        public ?EntityId $section,
    ) {
    }
}
