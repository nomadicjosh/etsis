<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicCalendar\Service\AcademicCalendarService;

/** The service authorizes, locks, verifies and audits. */
final readonly class CreatedAcademicYearQueryHandler implements QueryHandler
{
    public function __construct(private AcademicCalendarService $calendar)
    {
    }

    public function handle(CreatedAcademicYearQuery|Query $query): array
    {
        /** @var CreatedAcademicYearQuery $query */
        return $this->calendar->created(
            $query->id,
            $query->operation,
            $query->startYear,
            $query->references,
            $query->revision,
        );
    }
}
