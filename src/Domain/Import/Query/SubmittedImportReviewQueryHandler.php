<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\ImportQueueService;

final readonly class SubmittedImportReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private ImportQueueService $queue,
    ) {
    }

    public function handle(SubmittedImportReviewQuery|Query $query): array
    {
        /** @var SubmittedImportReviewQuery $query */
        return $this->queue->submitted($query->token);
    }
}
