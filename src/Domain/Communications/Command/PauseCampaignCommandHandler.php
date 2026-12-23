<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\CampaignService;

final readonly class PauseCampaignCommandHandler implements CommandHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(PauseCampaignCommand|Command $command): void
    {
        /** @var PauseCampaignCommand $command */
        $this->service->pause($command->id, $command->pause);
    }
}
