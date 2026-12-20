<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/**
 * Create or update a standing definition under a caller-supplied operation.
 */
final readonly class SaveStandingDefinitionCommand implements Command
{
    public function __construct(
        public ?EntityId $definition,
        public string $code,
        public string $title,
        public bool $active,
        public ?int $version,
        public EntityId $operation,
    ) {
    }
}
