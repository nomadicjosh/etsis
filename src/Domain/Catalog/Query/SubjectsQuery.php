<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of subjects. */
final readonly class SubjectsQuery implements Query
{
    public function __construct(
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
