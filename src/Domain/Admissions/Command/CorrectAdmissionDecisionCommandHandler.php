<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionCorrectionService;

final readonly class CorrectAdmissionDecisionCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionCorrectionService $corrections)
    {
    }

    public function handle(CorrectAdmissionDecisionCommand|Command $command): void
    {
        /** @var CorrectAdmissionDecisionCommand $command */
        $this->corrections->commit($command->application, $command->reviewToken);
    }
}
