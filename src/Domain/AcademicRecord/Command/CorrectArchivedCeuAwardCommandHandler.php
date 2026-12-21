<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicRecord\Service\ArchivedCeuCorrectionService;

final readonly class CorrectArchivedCeuAwardCommandHandler implements CommandHandler
{
    public function __construct(private ArchivedCeuCorrectionService $service)
    {
    }

    public function handle(CorrectArchivedCeuAwardCommand|Command $command): void
    {
        /** @var CorrectArchivedCeuAwardCommand $command */
        $m = $command;
        $this->service->confirm(
            $m->student,
            $m->section,
            $m->enrollment,
            $m->award,
            $m->operation,
            $m->version,
            $m->earnedMilli,
            $m->completedOn,
            $m->reason,
            $m->token,
        );
    }
}
