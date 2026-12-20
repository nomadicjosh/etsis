<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentProgramStatusService;

final readonly class StudentProgramStatusReviewQueryHandler implements QueryHandler
{
    public function __construct(private StudentProgramStatusService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentProgramStatusReviewQuery|Query $query): array
    {
        /** @var StudentProgramStatusReviewQuery $m */
        $m = $query;
        return $this->service->review($m->student, $m->assignment, $m->active, $m->revision, $m->reason);
    }
}
