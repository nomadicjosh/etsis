<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptFulfillmentService;

/** The service authorizes the reader and takes its locks. */
final readonly class TranscriptFulfillmentQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptFulfillmentService $fulfillment)
    {
    }

    public function handle(TranscriptFulfillmentQuery|Query $query): array
    {
        /** @var TranscriptFulfillmentQuery $query */
        return $this->fulfillment->current($query->request);
    }
}
