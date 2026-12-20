<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentPrimaryProgramService;

final readonly class StudentPrimaryProgramReviewQueryHandler implements QueryHandler
{
    public function __construct(private StudentPrimaryProgramService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentPrimaryProgramReviewQuery|Query $query): array
    {
        /** @var StudentPrimaryProgramReviewQuery $m */
        $m = $query;
        return $this->service->review($m->student, $m->assignment, $m->revision, $m->reason);
    }
}
