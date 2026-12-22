<?php

declare(strict_types=1);

namespace Domain\Access\Command;

use Codefy\CommandBus\Command;
use Domain\Access\Enum\DefinitionKind;
use Domain\Shared\ValueObject\EntityId;

final readonly class CreateAccessDefinitionCommand implements Command
{
    public function __construct(
        public DefinitionKind $kind,
        public EntityId $id,
        public string $name,
        public string $description,
    ) {
    }
}
