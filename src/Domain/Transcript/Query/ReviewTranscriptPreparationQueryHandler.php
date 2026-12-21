<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptFulfillmentService;

/** The service authorizes the reader and takes its locks. */
final readonly class ReviewTranscriptPreparationQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptFulfillmentService $fulfillment)
    {
    }

    public function handle(ReviewTranscriptPreparationQuery|Query $query): array
    {
        /** @var ReviewTranscriptPreparationQuery $query */
        return $this->fulfillment->review(
            $query->request,
            $query->layoutCode,
            $query->calculationProfile,
            $query->assignments,
        );
    }
}
