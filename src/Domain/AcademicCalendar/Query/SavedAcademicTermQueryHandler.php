<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicCalendar\Service\AcademicCalendarService;

/** The service authorizes, locks, verifies and audits. */
final readonly class SavedAcademicTermQueryHandler implements QueryHandler
{
    public function __construct(private AcademicCalendarService $calendar)
    {
    }

    public function handle(SavedAcademicTermQuery|Query $query): array
    {
        /** @var SavedAcademicTermQuery $query */
        return $this->calendar->savedTerm($query->id, $query->academicYear, $query->term, $query->revision);
    }
}
