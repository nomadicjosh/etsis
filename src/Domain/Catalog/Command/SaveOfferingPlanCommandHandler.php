<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\OfferingService;

final readonly class SaveOfferingPlanCommandHandler implements CommandHandler
{
    public function __construct(
        private OfferingService $offerings,
    ) {
    }

    public function handle(SaveOfferingPlanCommand|Command $command): void
    {
        /** @var SaveOfferingPlanCommand $command */
        $this->offerings->save($command->operation, $command->plan, $command->revision);
    }
}
