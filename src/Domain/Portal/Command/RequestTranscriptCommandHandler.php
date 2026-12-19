<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\CampusService;

final readonly class RequestTranscriptCommandHandler implements CommandHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(RequestTranscriptCommand|Command $command): void
    {
        /** @var RequestTranscriptCommand $command */
        $this->campus->requestTranscript($command->request, $command->student, $command->delivery, $command->recipient);
    }
}
