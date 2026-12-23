<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\PublicEventService;

final readonly class PublishPublicEventCommandHandler implements CommandHandler
{
    public function __construct(
        private PublicEventService $service,
    ) {
    }

    public function handle(PublishPublicEventCommand|Command $command): void
    {
        /** @var PublishPublicEventCommand $command */
        $this->service->publish($command->booking, $command->reviewToken);
    }
}
