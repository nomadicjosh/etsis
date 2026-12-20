<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentPrimaryProgramService;

final readonly class StudentPrimaryProgramHistoryQueryHandler implements QueryHandler
{
    public function __construct(private StudentPrimaryProgramService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentPrimaryProgramHistoryQuery|Query $query): array
    {
        /** @var StudentPrimaryProgramHistoryQuery $m */
        $m = $query;
        return $this->service->history($m->student, $m->cursor);
    }
}
