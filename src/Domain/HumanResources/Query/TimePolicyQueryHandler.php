<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\TimeApprovalPolicyService;

final readonly class TimePolicyQueryHandler implements QueryHandler
{
    public function __construct(
        private TimeApprovalPolicyService $service,
    ) {
    }

    public function handle(TimePolicyQuery|Query $query): array
    {
        /** @var TimePolicyQuery $query */
        return $this->service->view();
    }
}
