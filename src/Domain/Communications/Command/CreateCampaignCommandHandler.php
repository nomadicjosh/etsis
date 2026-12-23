<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\CampaignService;

final readonly class CreateCampaignCommandHandler implements CommandHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(CreateCampaignCommand|Command $command): void
    {
        /** @var CreateCampaignCommand $command */
        $this->service->create($command->subject, $command->body, $command->channel, $command->id);
    }
}
