<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/**
 * Read back a confirmed standing definition save; records nothing.
 */
final readonly class SavedStandingDefinitionQuery implements Query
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
