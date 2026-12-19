<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\AcademicTimetableService;

final readonly class TimetableContextQueryHandler implements QueryHandler
{
    public function __construct(
        private AcademicTimetableService $timetable,
    ) {
    }

    public function handle(TimetableContextQuery|Query $query): array
    {
        /** @var TimetableContextQuery $query */
        return $this->timetable->context();
    }
}
