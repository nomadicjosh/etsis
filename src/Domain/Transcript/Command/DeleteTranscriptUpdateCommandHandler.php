<?php

declare(strict_types=1);

namespace Domain\Transcript\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transcript\Service\TranscriptUpdatesService;

/** The service authorizes the owner, locks, records the audit entry and commits. */
final readonly class DeleteTranscriptUpdateCommandHandler implements CommandHandler
{
    public function __construct(private TranscriptUpdatesService $updates)
    {
    }

    public function handle(DeleteTranscriptUpdateCommand|Command $command): void
    {
        /** @var DeleteTranscriptUpdateCommand $command */
        $this->updates->delete($command->notice, $command->revision);
    }
}
