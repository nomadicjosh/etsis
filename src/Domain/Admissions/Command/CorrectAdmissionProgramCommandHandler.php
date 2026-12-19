<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionProgramCorrectionService;

final readonly class CorrectAdmissionProgramCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionProgramCorrectionService $programs)
    {
    }

    public function handle(CorrectAdmissionProgramCommand|Command $command): void
    {
        /** @var CorrectAdmissionProgramCommand $command */
        $this->programs->commit($command->application, $command->reviewToken);
    }
}
