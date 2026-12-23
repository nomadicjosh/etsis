<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Edit a building. */
final readonly class EditBuildingCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $code,
        public string $name,
        public string $revision,
    ) {
    }
}
