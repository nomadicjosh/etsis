<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\AcademicTimetableService;

final readonly class TimetableTermsQueryHandler implements QueryHandler
{
    public function __construct(
        private AcademicTimetableService $timetable,
    ) {
    }

    public function handle(TimetableTermsQuery|Query $query): array
    {
        /** @var TimetableTermsQuery $query */
        return $this->timetable->terms($query->search, $query->after);
    }
}
