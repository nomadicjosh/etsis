<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\WorkPursuitService;

final readonly class WorkReuseReviewQueryHandler implements QueryHandler
{
    public function __construct(private WorkPursuitService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(WorkReuseReviewQuery|Query $query): array
    {
        /** @var WorkReuseReviewQuery $query */
        $m = $query;
        return $this->service->reviewReuse($m->student, $m->assignment, $m->credits, $m->reason);
    }
}
