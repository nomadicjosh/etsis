<?php

declare(strict_types=1);

namespace Domain\Transcript\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transcript\Service\TranscriptReleasePolicyService;

/** The service authorizes, locks, verifies, audits and commits. */
final readonly class SaveTranscriptReleasePolicyCommandHandler implements CommandHandler
{
    public function __construct(private TranscriptReleasePolicyService $policies)
    {
    }

    public function handle(SaveTranscriptReleasePolicyCommand|Command $command): void
    {
        /** @var SaveTranscriptReleasePolicyCommand $command */
        $this->policies->save(
            $command->revision,
            $command->checks,
            $command->includeStanding,
            $command->standingDefinitions,
            $command->standingPresentation,
            $command->holdRules,
        );
    }
}
