<?php

declare(strict_types=1);

namespace Domain\Rules\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of course rules. */
final readonly class CourseRulesQuery implements Query
{
    public function __construct(
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
