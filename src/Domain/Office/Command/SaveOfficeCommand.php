<?php

declare(strict_types=1);

namespace Domain\Office\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Create or edit an office. */
final readonly class SaveOfficeCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $code,
        public string $name,
        public bool $active,
        public int $revision,
    ) {
    }
}
