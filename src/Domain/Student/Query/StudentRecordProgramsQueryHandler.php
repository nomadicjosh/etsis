<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentRecordService;

final readonly class StudentRecordProgramsQueryHandler implements QueryHandler
{
    public function __construct(private StudentRecordService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentRecordProgramsQuery|Query $query): array
    {
        /** @var StudentRecordProgramsQuery $m */
        $m = $query;
        return $this->service->programs($m->student, $m->after);
    }
}
