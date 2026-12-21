<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Change the category of a booking. */
final readonly class CategorizeBookingCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public ?EntityId $category,
        public int $version,
    ) {
    }
}
