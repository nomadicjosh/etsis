<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicCalendar\Service\AcademicCalendarService;

/** The service authorizes, locks, verifies and audits. */
final readonly class AcademicYearReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AcademicCalendarService $calendar)
    {
    }

    public function handle(AcademicYearReceiptQuery|Query $query): array
    {
        /** @var AcademicYearReceiptQuery $query */
        return $this->calendar->receipt($query->id, $query->operation);
    }
}
