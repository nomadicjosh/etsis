<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\ServiceFee\Service\ServiceFeeService;

final readonly class ServiceFeePoliciesQueryHandler implements QueryHandler
{
    public function __construct(
        private ServiceFeeService $service,
    ) {
    }

    public function handle(ServiceFeePoliciesQuery|Query $query): array
    {
        /** @var ServiceFeePoliciesQuery $query */
        return $this->service->policies();
    }
}
