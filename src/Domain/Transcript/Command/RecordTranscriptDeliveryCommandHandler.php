<?php

declare(strict_types=1);

namespace Domain\Transcript\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transcript\Service\TranscriptFulfillmentService;

/** The service authorizes, locks, verifies, audits and commits. */
final readonly class RecordTranscriptDeliveryCommandHandler implements CommandHandler
{
    public function __construct(private TranscriptFulfillmentService $fulfillment)
    {
    }

    public function handle(RecordTranscriptDeliveryCommand|Command $command): void
    {
        /** @var RecordTranscriptDeliveryCommand $command */
        $this->fulfillment->deliver(
            $command->request,
            $command->document,
            $command->operation,
            $command->version,
            $command->deliveredAt,
            $command->evidence,
            $command->reviewToken,
            $command->release,
            $command->holdRelease,
        );
    }
}
