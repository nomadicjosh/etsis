<?php

declare(strict_types=1);

namespace Domain\Transcript\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transcript\Service\TranscriptDesignService;

/** The service authorizes, locks, verifies and audits. */
final readonly class PublishTranscriptLayoutCommandHandler implements CommandHandler
{
    public function __construct(private TranscriptDesignService $layouts)
    {
    }

    public function handle(PublishTranscriptLayoutCommand|Command $command): void
    {
        /** @var PublishTranscriptLayoutCommand $command */
        $this->layouts->confirm($command->id, $command->version, $command->definition, $command->reason, $command->operation, $command->token);
    }
}
