<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicCalendar\Service\AcademicCalendarService;

final readonly class SaveAcademicTermCommandHandler implements CommandHandler
{
    public function __construct(
        private AcademicCalendarService $calendar,
    ) {
    }

    public function handle(SaveAcademicTermCommand|Command $command): void
    {
        /** @var SaveAcademicTermCommand $command */
        $this->calendar->saveTerm($command->id, $command->academicYear, $command->term, $command->revision);
    }
}
