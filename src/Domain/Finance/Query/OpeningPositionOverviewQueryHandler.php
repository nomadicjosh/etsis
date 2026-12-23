<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\OpeningPositionService;

final readonly class OpeningPositionOverviewQueryHandler implements QueryHandler
{
    public function __construct(
        private OpeningPositionService $service,
    ) {
    }

    public function handle(OpeningPositionOverviewQuery|Query $query): array
    {
        /** @var OpeningPositionOverviewQuery $query */
        return $this->service->overview($query->currency);
    }
}
