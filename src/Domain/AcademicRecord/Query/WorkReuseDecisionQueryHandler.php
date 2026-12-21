<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\WorkPursuitService;

final readonly class WorkReuseDecisionQueryHandler implements QueryHandler
{
    public function __construct(private WorkPursuitService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(WorkReuseDecisionQuery|Query $query): array
    {
        /** @var WorkReuseDecisionQuery $query */
        $m = $query;
        return $this->service->committedReuse($m->student, $m->token);
    }
}
