<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\ReceivedDirectoryPrivacyService;

final readonly class RecordReceivedDirectoryPrivacyCommandHandler implements CommandHandler
{
    public function __construct(
        private ReceivedDirectoryPrivacyService $service,
    ) {
    }

    public function handle(RecordReceivedDirectoryPrivacyCommand|Command $command): void
    {
        /** @var RecordReceivedDirectoryPrivacyCommand $command */
        $this->service->confirm($command->student, $command->request, $command->reviewToken);
    }
}
