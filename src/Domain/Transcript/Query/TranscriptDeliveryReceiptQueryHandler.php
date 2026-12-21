<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptFulfillmentService;

/** The service authorizes the reader and takes its locks. */
final readonly class TranscriptDeliveryReceiptQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptFulfillmentService $fulfillment)
    {
    }

    public function handle(TranscriptDeliveryReceiptQuery|Query $query): array
    {
        /** @var TranscriptDeliveryReceiptQuery $query */
        return $this->fulfillment->deliveryReceipt($query->request, $query->document, $query->operation);
    }
}
