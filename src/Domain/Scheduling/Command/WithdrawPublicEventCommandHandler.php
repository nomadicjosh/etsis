<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\PublicEventService;

final readonly class WithdrawPublicEventCommandHandler implements CommandHandler
{
    public function __construct(
        private PublicEventService $service,
    ) {
    }

    public function handle(WithdrawPublicEventCommand|Command $command): void
    {
        /** @var WithdrawPublicEventCommand $command */
        $this->service->withdraw($command->booking, $command->version);
    }
}
