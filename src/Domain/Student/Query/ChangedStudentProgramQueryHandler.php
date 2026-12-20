<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentProgramAssignmentService;

final readonly class ChangedStudentProgramQueryHandler implements QueryHandler
{
    public function __construct(private StudentProgramAssignmentService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(ChangedStudentProgramQuery|Query $query): array
    {
        /** @var ChangedStudentProgramQuery $m */
        $m = $query;
        return $this->service->changedResult($m->student, $m->token);
    }
}
