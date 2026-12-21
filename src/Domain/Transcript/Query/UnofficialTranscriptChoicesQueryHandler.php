<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptFulfillmentService;

/** The service authorizes the reader and takes its locks. */
final readonly class UnofficialTranscriptChoicesQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptFulfillmentService $fulfillment)
    {
    }

    public function handle(UnofficialTranscriptChoicesQuery|Query $query): array
    {
        /** @var UnofficialTranscriptChoicesQuery $query */
        return $this->fulfillment->unofficialChoices(
            $query->student,
            $query->staff,
            $query->continuingEducation,
            $query->assignments,
        );
    }
}
