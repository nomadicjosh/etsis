<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\CampaignService;

final readonly class RetireCampaignTemplateCommandHandler implements CommandHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(RetireCampaignTemplateCommand|Command $command): void
    {
        /** @var RetireCampaignTemplateCommand $command */
        $this->service->retireTemplate($command->id, $command->version, $command->retired);
    }
}
