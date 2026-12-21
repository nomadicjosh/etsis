<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptFulfillmentService;

/** The service authorizes the reader and takes its locks. */
final readonly class TranscriptDocumentQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptFulfillmentService $fulfillment)
    {
    }

    public function handle(TranscriptDocumentQuery|Query $query): array
    {
        /** @var TranscriptDocumentQuery $query */
        return $this->fulfillment->view($query->request, $query->document);
    }
}
