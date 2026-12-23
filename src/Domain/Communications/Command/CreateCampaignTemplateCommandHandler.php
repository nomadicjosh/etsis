<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\CampaignService;

final readonly class CreateCampaignTemplateCommandHandler implements CommandHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(CreateCampaignTemplateCommand|Command $command): void
    {
        /** @var CreateCampaignTemplateCommand $command */
        $this->service->createTemplate($command->subject, $command->body, $command->channel, $command->id);
    }
}
