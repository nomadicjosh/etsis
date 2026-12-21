<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicCalendar\Service\AcademicCalendarService;

/** The service authorizes, locks, verifies and audits. */
final readonly class PreviewTermTypeQueryHandler implements QueryHandler
{
    public function __construct(private AcademicCalendarService $calendar)
    {
    }

    public function handle(PreviewTermTypeQuery|Query $query): array
    {
        /** @var PreviewTermTypeQuery $query */
        return $this->calendar->previewType($query->type, $query->startYear);
    }
}
