<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentProgramAssignmentService;

final readonly class StudentProgramAssignmentReviewQueryHandler implements QueryHandler
{
    public function __construct(private StudentProgramAssignmentService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentProgramAssignmentReviewQuery|Query $query): array
    {
        /** @var StudentProgramAssignmentReviewQuery $m */
        $m = $query;
        return $this->service->review($m->student, $m->program, $m->entryTerm, $m->revision, $m->reason);
    }
}
