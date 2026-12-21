<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptFulfillmentService;

/** The service authorizes the reader and takes its locks. */
final readonly class UnofficialTranscriptQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptFulfillmentService $fulfillment)
    {
    }

    public function handle(UnofficialTranscriptQuery|Query $query): string
    {
        /** @var UnofficialTranscriptQuery $query */
        return $this->fulfillment->unofficial(
            $query->student,
            $query->staff,
            $query->continuingEducation,
            $query->layoutCode,
            $query->pdf,
            $query->calculationProfile,
            $query->assignments,
        );
    }
}
