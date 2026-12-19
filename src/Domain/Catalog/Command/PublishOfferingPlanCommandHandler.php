<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\OfferingService;

final readonly class PublishOfferingPlanCommandHandler implements CommandHandler
{
    public function __construct(
        private OfferingService $offerings,
    ) {
    }

    public function handle(PublishOfferingPlanCommand|Command $command): void
    {
        /** @var PublishOfferingPlanCommand $command */
        $this->offerings->publish($command->operation, $command->token);
    }
}
