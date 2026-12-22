<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\FederalExchangeService;

final readonly class FederalExchangeWorklistQueryHandler implements QueryHandler
{
    public function __construct(private FederalExchangeService $service)
    {
    }

    public function handle(FederalExchangeWorklistQuery|Query $query): array
    {
        /** @var FederalExchangeWorklistQuery $q */
        $q = $query;
        return $this->service->worklist($q->year, $q->filter, $q->after);
    }
}
