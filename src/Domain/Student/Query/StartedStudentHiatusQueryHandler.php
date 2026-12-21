<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\HiatusWorkflowService;
use Domain\Student\StudentHiatus;

/** The service authorizes, locks, verifies and audits. */
final readonly class StartedStudentHiatusQueryHandler implements QueryHandler
{
    public function __construct(private HiatusWorkflowService $workflow)
    {
    }

    public function handle(StartedStudentHiatusQuery|Query $query): array
    {
        /** @var StartedStudentHiatusQuery $query */
        return $this->workflow->started(
            new StudentHiatus($query->id, $query->student, $query->code, $query->dates),
            $query->note,
            $query->impact,
        );
    }
}
