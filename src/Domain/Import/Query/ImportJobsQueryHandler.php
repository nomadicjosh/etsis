<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\ImportQueueService;

final readonly class ImportJobsQueryHandler implements QueryHandler
{
    public function __construct(
        private ImportQueueService $queue,
    ) {
    }

    public function handle(ImportJobsQuery|Query $query): array
    {
        /** @var ImportJobsQuery $query */
        return $this->queue->page($query->after);
    }
}
