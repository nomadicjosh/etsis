<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptWorklistService;

/** The service authorizes the reader and takes its locks. */
final readonly class TranscriptWorkAssigneesQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptWorklistService $worklist)
    {
    }

    public function handle(TranscriptWorkAssigneesQuery|Query $query): array
    {
        /** @var TranscriptWorkAssigneesQuery $query */
        return $this->worklist->assignees($query->search, $query->after);
    }
}
