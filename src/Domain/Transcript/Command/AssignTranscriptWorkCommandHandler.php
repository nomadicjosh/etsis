<?php

declare(strict_types=1);

namespace Domain\Transcript\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transcript\Service\TranscriptWorklistService;

/** The service authorizes, locks, verifies, audits and commits. */
final readonly class AssignTranscriptWorkCommandHandler implements CommandHandler
{
    public function __construct(private TranscriptWorklistService $worklist)
    {
    }

    public function handle(AssignTranscriptWorkCommand|Command $command): void
    {
        /** @var AssignTranscriptWorkCommand $command */
        $this->worklist->save(
            $command->request,
            $command->version,
            $command->requestVersion,
            $command->assignee,
            $command->assigneePerson,
        );
    }
}
