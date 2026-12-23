<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\CampaignBackgroundService;

final readonly class ConfirmCampaignDeliveryCommandHandler implements CommandHandler
{
    public function __construct(
        private CampaignBackgroundService $service,
    ) {
    }

    public function handle(ConfirmCampaignDeliveryCommand|Command $command): void
    {
        /** @var ConfirmCampaignDeliveryCommand $command */
        $this->service->confirm($command->id, $command->reviewToken);
    }
}
