<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicRecord\Service\RegisteredCreditService;

final readonly class CorrectRegisteredCreditCommandHandler implements CommandHandler
{
    public function __construct(private RegisteredCreditService $credits)
    {
    }

    public function handle(CorrectRegisteredCreditCommand|Command $command): void
    {
        /** @var CorrectRegisteredCreditCommand $command */
        $m = $command;
        $this->credits->confirm(
            $m->student,
            $m->section,
            $m->enrollment,
            $m->operation,
            $m->expectedVersion,
            $m->expectedPosition,
            $m->previousRegisteredMilli,
            $m->registeredMilli,
            $m->reason,
            $m->acknowledged,
            $m->token,
        );
    }
}
