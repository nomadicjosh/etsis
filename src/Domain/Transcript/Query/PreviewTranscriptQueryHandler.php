<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptFulfillmentService;

/** The service authorizes the reader and takes its locks. */
final readonly class PreviewTranscriptQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptFulfillmentService $fulfillment)
    {
    }

    public function handle(PreviewTranscriptQuery|Query $query): string
    {
        /** @var PreviewTranscriptQuery $query */
        return $this->fulfillment->preview(
            $query->request,
            $query->operation,
            $query->revision,
            $query->reviewToken,
            $query->layoutCode,
            $query->calculationProfile,
            $query->assignments,
        );
    }
}
