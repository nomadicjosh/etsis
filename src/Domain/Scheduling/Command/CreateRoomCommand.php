<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Create a room under a caller-chosen id. */
final readonly class CreateRoomCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $code,
        public string $name,
        public EntityId $building,
        public int $capacity,
    ) {
    }
}
