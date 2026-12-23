<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\TimeApprovalPolicyService;

final readonly class ReviewTimePolicyQueryHandler implements QueryHandler
{
    public function __construct(
        private TimeApprovalPolicyService $service,
    ) {
    }

    public function handle(ReviewTimePolicyQuery|Query $query): array
    {
        /** @var ReviewTimePolicyQuery $query */
        return $this->service->review($query->rules, $query->version, $query->reason);
    }
}
