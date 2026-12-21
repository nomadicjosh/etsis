<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\WorkPursuitService;

final readonly class WorkPursuitReviewQueryHandler implements QueryHandler
{
    public function __construct(private WorkPursuitService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(WorkPursuitReviewQuery|Query $query): array
    {
        /** @var WorkPursuitReviewQuery $query */
        $m = $query;
        return $this->service->review($m->student, $m->credit, $m->assignment, $m->action, $m->reason);
    }
}
