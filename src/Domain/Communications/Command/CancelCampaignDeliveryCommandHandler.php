<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\CampaignBackgroundService;

final readonly class CancelCampaignDeliveryCommandHandler implements CommandHandler
{
    public function __construct(
        private CampaignBackgroundService $service,
    ) {
    }

    public function handle(CancelCampaignDeliveryCommand|Command $command): void
    {
        /** @var CancelCampaignDeliveryCommand $command */
        $this->service->cancel($command->id, $command->version);
    }
}
