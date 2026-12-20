<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/**
 * List standing definitions for setup or for choosing.
 */
final readonly class StandingDefinitionsQuery implements Query
{
    public function __construct(
        public string $search,
        public ?EntityId $after,
        public bool $setup,
    ) {
    }
}
