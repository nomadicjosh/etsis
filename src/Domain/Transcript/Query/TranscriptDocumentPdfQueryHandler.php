<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptFulfillmentService;

/** The service authorizes the reader and takes its locks. */
final readonly class TranscriptDocumentPdfQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptFulfillmentService $fulfillment)
    {
    }

    public function handle(TranscriptDocumentPdfQuery|Query $query): string
    {
        /** @var TranscriptDocumentPdfQuery $query */
        return $this->fulfillment->pdf($query->request, $query->document);
    }
}
