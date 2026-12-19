<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\SpecializationPolicyService;

/** The service checks the expected revision and audits the change. */
final readonly class SaveProgramSpecializationPolicyCommandHandler implements CommandHandler
{
    public function __construct(
        private SpecializationPolicyService $policies,
    ) {
    }

    public function handle(SaveProgramSpecializationPolicyCommand|Command $command): void
    {
        /** @var SaveProgramSpecializationPolicyCommand $command */
        $this->policies->saveProgram(
            $command->program,
            $command->revision,
            $command->minimum,
            $command->maximum,
            $command->componentSharing,
            $command->kindLimits,
            $command->componentExclusions,
        );
    }
}
