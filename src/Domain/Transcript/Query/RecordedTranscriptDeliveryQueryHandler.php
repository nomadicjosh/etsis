<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptFulfillmentService;

/** The service authorizes the reader and takes its locks. */
final readonly class RecordedTranscriptDeliveryQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptFulfillmentService $fulfillment)
    {
    }

    public function handle(RecordedTranscriptDeliveryQuery|Query $query): array
    {
        /** @var RecordedTranscriptDeliveryQuery $query */
        return $this->fulfillment->delivered(
            $query->request,
            $query->document,
            $query->operation,
            $query->version,
            $query->deliveredAt,
            $query->evidence,
            $query->release,
            $query->holdRelease,
        );
    }
}
