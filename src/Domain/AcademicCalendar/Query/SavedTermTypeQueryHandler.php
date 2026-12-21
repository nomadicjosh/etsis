<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicCalendar\Service\AcademicCalendarService;

/** The service authorizes, locks, verifies and audits. */
final readonly class SavedTermTypeQueryHandler implements QueryHandler
{
    public function __construct(private AcademicCalendarService $calendar)
    {
    }

    public function handle(SavedTermTypeQuery|Query $query): array
    {
        /** @var SavedTermTypeQuery $query */
        return $this->calendar->savedType($query->type, $query->version);
    }
}
