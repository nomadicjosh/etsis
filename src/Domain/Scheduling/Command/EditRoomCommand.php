<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Edit a room. */
final readonly class EditRoomCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $code,
        public string $name,
        public EntityId $building,
        public int $capacity,
        public string $revision,
    ) {
    }
}
