<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicRecord\Service\RemovedAttemptCorrectionService;

final readonly class CorrectRemovedAttemptCommandHandler implements CommandHandler
{
    public function __construct(private RemovedAttemptCorrectionService $corrections)
    {
    }

    public function handle(CorrectRemovedAttemptCommand|Command $command): void
    {
        /** @var CorrectRemovedAttemptCommand $m */
        $m = $command;
        $this->corrections->confirm(
            $m->student,
            $m->section,
            $m->enrollment,
            $m->operation,
            $m->version,
            $m->milli,
            $m->reason,
            $m->proof,
        );
    }
}
