<?php

declare(strict_types=1);

namespace Domain\Transcript\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transcript\Service\TranscriptCalculationPolicyService;

/** The service authorizes, locks, verifies and audits. */
final readonly class PublishTranscriptCalculationPolicyCommandHandler implements CommandHandler
{
    public function __construct(private TranscriptCalculationPolicyService $policies)
    {
    }

    public function handle(PublishTranscriptCalculationPolicyCommand|Command $command): void
    {
        /** @var PublishTranscriptCalculationPolicyCommand $command */
        $this->policies->confirm($command->operation, $command->version, $command->definition, $command->reason, $command->revision, $command->token);
    }
}
