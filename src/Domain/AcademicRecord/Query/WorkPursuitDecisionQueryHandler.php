<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\WorkPursuitService;

final readonly class WorkPursuitDecisionQueryHandler implements QueryHandler
{
    public function __construct(private WorkPursuitService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(WorkPursuitDecisionQuery|Query $query): array
    {
        /** @var WorkPursuitDecisionQuery $query */
        $m = $query;
        return $this->service->committed($m->student, $m->credit, $m->token);
    }
}
