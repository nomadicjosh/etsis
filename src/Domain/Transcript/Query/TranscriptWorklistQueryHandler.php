<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptWorklistService;

/** The service authorizes the reader and takes its locks. */
final readonly class TranscriptWorklistQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptWorklistService $worklist)
    {
    }

    public function handle(TranscriptWorklistQuery|Query $query): array
    {
        /** @var TranscriptWorklistQuery $query */
        return $this->worklist->page(
            $query->scope,
            $query->status,
            $query->search,
            $query->after,
            $query->held,
        );
    }
}
