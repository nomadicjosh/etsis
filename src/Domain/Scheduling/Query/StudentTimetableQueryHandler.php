<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\AcademicTimetableService;

final readonly class StudentTimetableQueryHandler implements QueryHandler
{
    public function __construct(
        private AcademicTimetableService $timetable,
    ) {
    }

    public function handle(StudentTimetableQuery|Query $query): array
    {
        /** @var StudentTimetableQuery $query */
        return $this->timetable->timetable($query->term, $query->date, $query->view);
    }
}
