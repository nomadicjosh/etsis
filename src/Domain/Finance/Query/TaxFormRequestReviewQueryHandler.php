<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\TaxFormRequestService;

final readonly class TaxFormRequestReviewQueryHandler implements QueryHandler
{
    public function __construct(private TaxFormRequestService $requests)
    {
    }

    public function handle(TaxFormRequestReviewQuery|Query $query): array
    {
        /** @var TaxFormRequestReviewQuery $query */
        return $this->requests->review($query->id);
    }
}
