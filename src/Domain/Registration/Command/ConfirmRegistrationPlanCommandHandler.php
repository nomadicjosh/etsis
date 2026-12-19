<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\RegistrationBatchService;

final readonly class ConfirmRegistrationPlanCommandHandler implements CommandHandler
{
    public function __construct(
        private RegistrationBatchService $registrations,
    ) {
    }

    public function handle(ConfirmRegistrationPlanCommand|Command $command): void
    {
        /** @var ConfirmRegistrationPlanCommand $command */
        $this->registrations->commitPlan(
            $command->operation,
            $command->selection,
            $command->revision,
            $command->reviewToken,
            $command->byStaff,
        );
    }
}
