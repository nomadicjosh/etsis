<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Saves a report definition. */
final readonly class SaveRelationalReportCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
        public int $version,
        public string $name,
        public array $definition,
    ) {
    }
}
