<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\ImportQueueService;

final readonly class ImportNoticesQueryHandler implements QueryHandler
{
    public function __construct(
        private ImportQueueService $queue,
    ) {
    }

    public function handle(ImportNoticesQuery|Query $query): array
    {
        /** @var ImportNoticesQuery $query */
        return $this->queue->notices($query->unread, $query->after);
    }
}
