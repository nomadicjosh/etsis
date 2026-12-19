<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicCalendar\Service\AcademicCalendarService;

final readonly class AcademicTermQueryHandler implements QueryHandler
{
    public function __construct(
        private AcademicCalendarService $calendar,
    ) {
    }

    public function handle(AcademicTermQuery|Query $query): array
    {
        /** @var AcademicTermQuery $query */
        return $this->calendar->term($query->id);
    }
}
