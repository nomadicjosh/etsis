<?php

declare(strict_types=1);

namespace Domain\Support\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Support\Service\HistoryCheckService;

final readonly class RecordedHistoryCheckQueryHandler implements QueryHandler
{
    public function __construct(
        private HistoryCheckService $checks,
    ) {
    }

    public function handle(RecordedHistoryCheckQuery|Query $query): array
    {
        /** @var RecordedHistoryCheckQuery $query */
        return $this->checks->recorded($query->kind, $query->id, $query->receipt);
    }
}
