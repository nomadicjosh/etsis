<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\RegistrationService;

final readonly class DropCourseCommandHandler implements CommandHandler
{
    public function __construct(
        private RegistrationService $registration,
    ) {
    }

    public function handle(DropCourseCommand|Command $command): void
    {
        /** @var DropCourseCommand $command */
        $this->registration->dropReviewed(
            $command->student,
            $command->section,
            $command->enrollment,
            $command->version,
            $command->operation,
            $command->revision,
            $command->effectiveOn,
        );
    }
}
