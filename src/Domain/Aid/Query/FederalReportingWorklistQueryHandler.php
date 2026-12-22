<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\FederalExchangeService;

final readonly class FederalReportingWorklistQueryHandler implements QueryHandler
{
    public function __construct(private FederalExchangeService $service)
    {
    }

    public function handle(FederalReportingWorklistQuery|Query $query): array
    {
        /** @var FederalReportingWorklistQuery $q */
        $q = $query;
        return $this->service->reportingWorklist($q->year, $q->filter, $q->after);
    }
}
