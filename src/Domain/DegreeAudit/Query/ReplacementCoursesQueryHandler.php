<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementAdjustmentService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class ReplacementCoursesQueryHandler implements QueryHandler
{
    public function __construct(private RequirementAdjustmentService $adjustments)
    {
    }

    public function handle(ReplacementCoursesQuery|Query $query): array
    {
        /** @var ReplacementCoursesQuery $query */
        return $this->adjustments->replacementCourses(
            $query->student,
            $query->assignment,
            $query->search,
            $query->after,
            $query->specialization,
        );
    }
}
