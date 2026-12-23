<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\CampaignService;

final readonly class DraftCampaignFromTemplateCommandHandler implements CommandHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(DraftCampaignFromTemplateCommand|Command $command): void
    {
        /** @var DraftCampaignFromTemplateCommand $command */
        $this->service->draftFromTemplate($command->template, $command->version, $command->draft);
    }
}
