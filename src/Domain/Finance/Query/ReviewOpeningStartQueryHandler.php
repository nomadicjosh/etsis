<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\OpeningPositionService;

final readonly class ReviewOpeningStartQueryHandler implements QueryHandler
{
    public function __construct(
        private OpeningPositionService $service,
    ) {
    }

    public function handle(ReviewOpeningStartQuery|Query $query): array
    {
        /** @var ReviewOpeningStartQuery $query */
        return $this->service->reviewStart($query->currency, $query->input, $query->reason);
    }
}
