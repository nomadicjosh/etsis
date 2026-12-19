<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\SpecializationPolicyService;

/** The service checks the expected revision and audits the change. */
final readonly class SaveInstitutionSpecializationPolicyCommandHandler implements CommandHandler
{
    public function __construct(
        private SpecializationPolicyService $policies,
    ) {
    }

    public function handle(SaveInstitutionSpecializationPolicyCommand|Command $command): void
    {
        /** @var SaveInstitutionSpecializationPolicyCommand $command */
        $this->policies->saveInstitution($command->revision, $command->maximum, $command->default);
    }
}
