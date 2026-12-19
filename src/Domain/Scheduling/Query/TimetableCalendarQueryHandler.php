<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\AcademicTimetableExport;

/** Prepares a snapshot only; the audit entry is the sole write. */
final readonly class TimetableCalendarQueryHandler implements QueryHandler
{
    public function __construct(
        private AcademicTimetableExport $export,
    ) {
    }

    public function handle(TimetableCalendarQuery|Query $query): string
    {
        /** @var TimetableCalendarQuery $query */
        return $this->export->prepare($query->term, $query->revision, $query->date, $query->view);
    }
}
