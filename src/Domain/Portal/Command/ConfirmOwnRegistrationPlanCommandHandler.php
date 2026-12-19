<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\CampusService;

final readonly class ConfirmOwnRegistrationPlanCommandHandler implements CommandHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(ConfirmOwnRegistrationPlanCommand|Command $command): void
    {
        /** @var ConfirmOwnRegistrationPlanCommand $command */
        $this->campus->registerPlan(
            $command->selection,
            $command->operation,
            $command->revision,
            $command->reviewToken,
        );
    }
}
