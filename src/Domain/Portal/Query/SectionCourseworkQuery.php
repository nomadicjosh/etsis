<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Working scores for the signed-in learner in one section; not final grade evidence. */
final readonly class SectionCourseworkQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public ?EntityId $enrollment = null,
    ) {
    }
}
