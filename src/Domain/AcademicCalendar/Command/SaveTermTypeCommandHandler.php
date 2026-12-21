<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicCalendar\Service\AcademicCalendarService;

/** The service authorizes, locks, verifies and audits. */
final readonly class SaveTermTypeCommandHandler implements CommandHandler
{
    public function __construct(private AcademicCalendarService $calendar)
    {
    }

    public function handle(SaveTermTypeCommand|Command $command): void
    {
        /** @var SaveTermTypeCommand $command */
        $this->calendar->saveType($command->type, $command->version);
    }
}
