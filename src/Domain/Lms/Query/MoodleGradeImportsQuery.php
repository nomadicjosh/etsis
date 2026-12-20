<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A section's imported Moodle results and intake status. */
final readonly class MoodleGradeImportsQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public ?EntityId $after = null,
    ) {
    }
}
