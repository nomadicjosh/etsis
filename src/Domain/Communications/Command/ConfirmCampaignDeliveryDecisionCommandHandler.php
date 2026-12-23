<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\CampaignBackgroundService;

final readonly class ConfirmCampaignDeliveryDecisionCommandHandler implements CommandHandler
{
    public function __construct(
        private CampaignBackgroundService $service,
    ) {
    }

    public function handle(ConfirmCampaignDeliveryDecisionCommand|Command $command): void
    {
        /** @var ConfirmCampaignDeliveryDecisionCommand $command */
        $this->service->confirmDeliveryDecision($command->id, $command->delivery, $command->reviewToken);
    }
}
