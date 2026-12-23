<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\CampaignService;

final readonly class EditCampaignCommandHandler implements CommandHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(EditCampaignCommand|Command $command): void
    {
        /** @var EditCampaignCommand $command */
        $this->service->edit($command->id, $command->subject, $command->body, $command->version);
    }
}
