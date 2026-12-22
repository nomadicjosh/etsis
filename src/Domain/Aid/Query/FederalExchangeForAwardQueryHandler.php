<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\FederalExchangeService;

final readonly class FederalExchangeForAwardQueryHandler implements QueryHandler
{
    public function __construct(private FederalExchangeService $service)
    {
    }

    public function handle(FederalExchangeForAwardQuery|Query $query): array
    {
        /** @var FederalExchangeForAwardQuery $q */
        $q = $query;
        return $this->service->forAward($q->student, $q->year);
    }
}
