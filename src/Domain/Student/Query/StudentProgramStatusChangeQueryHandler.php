<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentProgramStatusService;

final readonly class StudentProgramStatusChangeQueryHandler implements QueryHandler
{
    public function __construct(private StudentProgramStatusService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentProgramStatusChangeQuery|Query $query): array
    {
        /** @var StudentProgramStatusChangeQuery $m */
        $m = $query;
        return $this->service->changed($m->student, $m->assignment, $m->token);
    }
}
