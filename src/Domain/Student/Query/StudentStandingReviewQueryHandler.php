<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentStandingService;

final readonly class StudentStandingReviewQueryHandler implements QueryHandler
{
    public function __construct(private StudentStandingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentStandingReviewQuery|Query $query): array
    {
        /** @var StudentStandingReviewQuery $m */
        $m = $query;
        return $this->service->review(
            $m->student,
            $m->pursuit,
            $m->rows,
            $m->revision,
            $m->reason,
            $m->historicalEvidence,
            $m->proposal,
        );
    }
}
