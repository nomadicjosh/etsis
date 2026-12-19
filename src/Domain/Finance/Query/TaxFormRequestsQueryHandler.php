<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\TaxFormRequestService;

final readonly class TaxFormRequestsQueryHandler implements QueryHandler
{
    public function __construct(private TaxFormRequestService $requests)
    {
    }

    public function handle(TaxFormRequestsQuery|Query $query): array
    {
        /** @var TaxFormRequestsQuery $query */
        return $this->requests->page($query->student, $query->after);
    }
}
