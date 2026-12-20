<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The decision this staff member confirmed from the review; records nothing. */
final readonly class MoodleGradeDecisionQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public EntityId $candidate,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
