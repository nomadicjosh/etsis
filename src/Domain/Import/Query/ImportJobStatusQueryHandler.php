<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\ImportQueueService;

final readonly class ImportJobStatusQueryHandler implements QueryHandler
{
    public function __construct(
        private ImportQueueService $queue,
    ) {
    }

    public function handle(ImportJobStatusQuery|Query $query): array
    {
        /** @var ImportJobStatusQuery $query */
        return $this->queue->status($query->id);
    }
}
