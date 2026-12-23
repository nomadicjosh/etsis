<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\OpeningPositionService;

final readonly class ReviewOpeningPageQueryHandler implements QueryHandler
{
    public function __construct(
        private OpeningPositionService $service,
    ) {
    }

    public function handle(ReviewOpeningPageQuery|Query $query): array
    {
        /** @var ReviewOpeningPageQuery $query */
        return $this->service->reviewPage($query->currency, $query->size, $query->reason);
    }
}
