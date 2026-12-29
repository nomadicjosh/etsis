<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One standing review: the original decision, the corrected GPA and the retained policy's outcome. */
final readonly class StandingCorrectionReviewQuery implements Query
{
    public function __construct(public EntityId $review)
    {
    }
}
