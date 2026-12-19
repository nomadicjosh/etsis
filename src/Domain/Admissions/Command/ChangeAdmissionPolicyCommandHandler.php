<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionPolicyService;

final readonly class ChangeAdmissionPolicyCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionPolicyService $policies)
    {
    }

    public function handle(ChangeAdmissionPolicyCommand|Command $command): void
    {
        /** @var ChangeAdmissionPolicyCommand $command */
        $this->policies->save($command->area, $command->value, $command->revision);
    }
}
