<?php

declare(strict_types=1);

namespace Domain\Support\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Support\Service\HistoryCheckService;

final readonly class HistoryCheckReceiptsQueryHandler implements QueryHandler
{
    public function __construct(
        private HistoryCheckService $checks,
    ) {
    }

    public function handle(HistoryCheckReceiptsQuery|Query $query): array
    {
        /** @var HistoryCheckReceiptsQuery $query */
        return $this->checks->history($query->kind, $query->id, $query->after);
    }
}
