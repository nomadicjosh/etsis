<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\CampaignService;

final readonly class QueueCampaignCommandHandler implements CommandHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(QueueCampaignCommand|Command $command): void
    {
        /** @var QueueCampaignCommand $command */
        $this->service->queue($command->id, $command->recipients, $command->version, $command->smsReview);
    }
}
