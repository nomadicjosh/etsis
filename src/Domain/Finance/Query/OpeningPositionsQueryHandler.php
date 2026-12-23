<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\OpeningPositionService;

final readonly class OpeningPositionsQueryHandler implements QueryHandler
{
    public function __construct(
        private OpeningPositionService $service,
    ) {
    }

    public function handle(OpeningPositionsQuery|Query $query): array
    {
        /** @var OpeningPositionsQuery $query */
        return $this->service->positions($query->currency, $query->after);
    }
}
