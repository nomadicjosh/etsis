<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentProgramStatusService;

final readonly class StudentProgramStatusHistoryQueryHandler implements QueryHandler
{
    public function __construct(private StudentProgramStatusService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentProgramStatusHistoryQuery|Query $query): array
    {
        /** @var StudentProgramStatusHistoryQuery $m */
        $m = $query;
        return $this->service->history($m->student, $m->assignment, $m->cursor);
    }
}
