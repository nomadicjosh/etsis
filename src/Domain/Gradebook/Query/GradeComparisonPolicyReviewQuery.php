<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;

/** Seal a review proof for publishing grade-comparison rules. */
final readonly class GradeComparisonPolicyReviewQuery implements Query
{
    public function __construct(
        public array $rules,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
