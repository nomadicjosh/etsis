<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\CourseDropService;

final readonly class CourseDropPlanReviewQueryHandler implements QueryHandler
{
    public function __construct(private CourseDropService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(CourseDropPlanReviewQuery|Query $query): array
    {
        /** @var CourseDropPlanReviewQuery $q */
        $q = $query;
        return $this->service->reviewPlan($q->selection, $q->byStaff, expectedEnrollments: $q->expectedEnrollments);
    }
}
