<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\OpeningPositionService;

final readonly class ReviewOpeningActivationQueryHandler implements QueryHandler
{
    public function __construct(
        private OpeningPositionService $service,
    ) {
    }

    public function handle(ReviewOpeningActivationQuery|Query $query): array
    {
        /** @var ReviewOpeningActivationQuery $query */
        return $this->service->reviewActivation($query->currency, $query->reconciliation, $query->reason);
    }
}
