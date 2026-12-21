<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicCalendar\Service\AcademicCalendarService;

/** The service authorizes, locks, verifies and audits. */
final readonly class CreateAcademicYearCommandHandler implements CommandHandler
{
    public function __construct(private AcademicCalendarService $calendar)
    {
    }

    public function handle(CreateAcademicYearCommand|Command $command): void
    {
        /** @var CreateAcademicYearCommand $command */
        $this->calendar->create(
            $command->id,
            $command->operation,
            $command->startYear,
            $command->references,
            $command->revision,
        );
    }
}
