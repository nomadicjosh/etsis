<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of a student's assignment scores. */
final readonly class ScorePageQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public ?EntityId $after,
        public EntityId $enrollment,
    ) {
    }
}
