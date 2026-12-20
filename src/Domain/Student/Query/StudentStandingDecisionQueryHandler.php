<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentStandingService;

final readonly class StudentStandingDecisionQueryHandler implements QueryHandler
{
    public function __construct(private StudentStandingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentStandingDecisionQuery|Query $query): array
    {
        /** @var StudentStandingDecisionQuery $m */
        $m = $query;
        return $this->service->committed(
            $m->student,
            $m->pursuit,
            $m->operation,
            $m->rows,
            $m->revision,
            $m->reason,
            $m->token,
            $m->historicalEvidence,
            $m->proposal,
        );
    }
}
