<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One imported Moodle result with its current grade choices. */
final readonly class MoodleGradeResultQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public EntityId $candidate,
        public ?EntityId $assignment = null,
    ) {
    }
}
