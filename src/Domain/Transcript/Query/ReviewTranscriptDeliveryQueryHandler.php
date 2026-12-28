<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptFulfillmentService;

/** The service authorizes the reader and takes its locks. */
final readonly class ReviewTranscriptDeliveryQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptFulfillmentService $fulfillment)
    {
    }

    public function handle(ReviewTranscriptDeliveryQuery|Query $query): array
    {
        /** @var ReviewTranscriptDeliveryQuery $query */
        return $this->fulfillment->reviewDelivery(
            $query->request,
            $query->document,
            $query->version,
            $query->deliveredAt,
            $query->evidence,
            $query->release,
            $query->holdRelease,
        );
    }
}
