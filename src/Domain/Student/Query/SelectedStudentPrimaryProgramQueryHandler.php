<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentPrimaryProgramService;

final readonly class SelectedStudentPrimaryProgramQueryHandler implements QueryHandler
{
    public function __construct(private StudentPrimaryProgramService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SelectedStudentPrimaryProgramQuery|Query $query): array
    {
        /** @var SelectedStudentPrimaryProgramQuery $m */
        $m = $query;
        return $this->service->selected($m->student, $m->assignment, $m->token);
    }
}
