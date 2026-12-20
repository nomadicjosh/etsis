<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\ServiceFee\Service\ServiceFeeService;

final readonly class ServiceFeesQueryHandler implements QueryHandler
{
    public function __construct(
        private ServiceFeeService $service,
    ) {
    }

    public function handle(ServiceFeesQuery|Query $query): array
    {
        /** @var ServiceFeesQuery $query */
        return $this->service->page($query->person, "staff", $query->after, fee: $query->fee);
    }
}
