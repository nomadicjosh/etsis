<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicCalendar\Service\AcademicCalendarService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReviewAcademicYearQueryHandler implements QueryHandler
{
    public function __construct(private AcademicCalendarService $calendar)
    {
    }

    public function handle(ReviewAcademicYearQuery|Query $query): array
    {
        /** @var ReviewAcademicYearQuery $query */
        return $this->calendar->review($query->startYear);
    }
}
