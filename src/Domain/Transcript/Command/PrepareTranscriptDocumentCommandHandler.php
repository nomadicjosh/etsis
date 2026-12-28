<?php

declare(strict_types=1);

namespace Domain\Transcript\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transcript\Service\TranscriptFulfillmentService;

/** The service authorizes, locks, verifies, audits and commits. */
final readonly class PrepareTranscriptDocumentCommandHandler implements CommandHandler
{
    public function __construct(private TranscriptFulfillmentService $fulfillment)
    {
    }

    public function handle(PrepareTranscriptDocumentCommand|Command $command): void
    {
        /** @var PrepareTranscriptDocumentCommand $command */
        $this->fulfillment->prepare(
            $command->request,
            $command->operation,
            $command->revision,
            $command->releaseReviewed,
            $command->reviewToken,
            $command->layoutCode,
            $command->release,
            $command->calculationProfile,
            $command->assignments,
            $command->holdRelease,
        );
    }
}
