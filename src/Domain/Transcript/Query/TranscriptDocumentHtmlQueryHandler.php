<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptFulfillmentService;

/** The service authorizes the reader and takes its locks. */
final readonly class TranscriptDocumentHtmlQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptFulfillmentService $fulfillment)
    {
    }

    public function handle(TranscriptDocumentHtmlQuery|Query $query): string
    {
        /** @var TranscriptDocumentHtmlQuery $query */
        return $this->fulfillment->html($query->request, $query->document);
    }
}
