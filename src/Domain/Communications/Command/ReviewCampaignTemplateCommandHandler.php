<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\CampaignService;

final readonly class ReviewCampaignTemplateCommandHandler implements CommandHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(ReviewCampaignTemplateCommand|Command $command): void
    {
        /** @var ReviewCampaignTemplateCommand $command */
        $this->service->reviewTemplate($command->id, $command->version, $command->action);
    }
}
