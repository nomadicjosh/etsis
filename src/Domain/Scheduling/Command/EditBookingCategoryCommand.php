<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Edit a booking category. */
final readonly class EditBookingCategoryCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $code,
        public string $name,
        public string $tone,
        public bool $active,
        public int $version,
    ) {
    }
}
