<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\TimeApprovalPolicyService;

final readonly class TimePolicyPublicationQueryHandler implements QueryHandler
{
    public function __construct(
        private TimeApprovalPolicyService $service,
    ) {
    }

    public function handle(TimePolicyPublicationQuery|Query $query): array
    {
        /** @var TimePolicyPublicationQuery $query */
        return $this->service->published(
            $query->operation,
            $query->rules,
            $query->version,
            $query->reason,
            $query->token
        );
    }
}
