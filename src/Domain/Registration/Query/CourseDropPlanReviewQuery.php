<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Registration\ValueObject\RegistrationPlanSelection;

/** Reviews a multi-course drop plan and seals its proof; nothing is recorded. */
final readonly class CourseDropPlanReviewQuery implements Query
{
    /** @param array<mixed> $expectedEnrollments */
    public function __construct(
        public RegistrationPlanSelection $selection,
        public bool $byStaff,
        public array $expectedEnrollments = [],
    ) {
    }
}
