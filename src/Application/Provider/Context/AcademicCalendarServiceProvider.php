<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** AcademicCalendar bounded context: binds the ports declared under Domain\AcademicCalendar. */
final class AcademicCalendarServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\AcademicCalendar\Repository\AcademicCalendarRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAcademicCalendarRepository::class,
        ];
    }
}
