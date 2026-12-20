<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentProgramAssignmentService;

final readonly class AssignedStudentProgramQueryHandler implements QueryHandler
{
    public function __construct(private StudentProgramAssignmentService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AssignedStudentProgramQuery|Query $query): array
    {
        /** @var AssignedStudentProgramQuery $m */
        $m = $query;
        return $this->service->assignedResult($m->student, $m->token);
    }
}
