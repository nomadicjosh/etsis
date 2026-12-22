<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AidService;

final readonly class AidChartQueryHandler implements QueryHandler
{
    public function __construct(private AidService $service)
    {
    }

    public function handle(AidChartQuery|Query $query): array
    {
        /** @var AidChartQuery $q */
        $q = $query;
        return $this->service->chart($q->currency, $q->after);
    }
}
