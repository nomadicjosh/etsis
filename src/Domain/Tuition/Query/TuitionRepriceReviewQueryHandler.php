<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\TuitionService;

final readonly class TuitionRepriceReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private TuitionService $service,
    ) {
    }

    public function handle(TuitionRepriceReviewQuery|Query $query): array
    {
        /** @var TuitionRepriceReviewQuery $query */
        return $this->service->reviewReprice($query->bill, $query->version, $query->reason);
    }
}
