<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\ImportQueueService;

final readonly class StagedImportReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private ImportQueueService $queue,
    ) {
    }

    public function handle(StagedImportReviewQuery|Query $query): array
    {
        /** @var StagedImportReviewQuery $query */
        return $this->queue->staged($query->id, $query->secret, $query->target, $query->preview);
    }
}
