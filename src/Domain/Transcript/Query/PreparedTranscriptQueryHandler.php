<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptFulfillmentService;

/** The service authorizes the reader and takes its locks. */
final readonly class PreparedTranscriptQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptFulfillmentService $fulfillment)
    {
    }

    public function handle(PreparedTranscriptQuery|Query $query): array
    {
        /** @var PreparedTranscriptQuery $query */
        return $this->fulfillment->prepared(
            $query->request,
            $query->operation,
            $query->revision,
            $query->layoutCode,
            $query->release,
            $query->calculationProfile,
            $query->assignments,
            $query->holdRelease,
        );
    }
}
