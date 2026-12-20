<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/**
 * Read one standing definition for setup.
 */
final readonly class StandingDefinitionQuery implements Query
{
    public function __construct(
        public EntityId $definition,
    ) {
    }
}
