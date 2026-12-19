<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\CampusService;

final readonly class ChangeTranscriptRequestStatusCommandHandler implements CommandHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(ChangeTranscriptRequestStatusCommand|Command $command): void
    {
        /** @var ChangeTranscriptRequestStatusCommand $command */
        $this->campus->transitionTranscript($command->request, $command->status, $command->version);
    }
}
