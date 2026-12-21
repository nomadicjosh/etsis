<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptWorklistService;

/** The service authorizes the reader and takes its locks. */
final readonly class TranscriptWorkAssignmentQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptWorklistService $worklist)
    {
    }

    public function handle(TranscriptWorkAssignmentQuery|Query $query): array
    {
        /** @var TranscriptWorkAssignmentQuery $query */
        return $this->worklist->view($query->request);
    }
}
