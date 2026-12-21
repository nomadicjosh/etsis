<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Request a reviewed recurring booking. */
final readonly class RequestBookingSeriesCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public ?EntityId $room,
        public string $title,
        public array $pattern,
        public string $revision,
        public ?EntityId $category,
        public ?EntityId $section,
    ) {
    }
}
