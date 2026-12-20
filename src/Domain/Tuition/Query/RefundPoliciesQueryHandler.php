<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\RefundService;

final readonly class RefundPoliciesQueryHandler implements QueryHandler
{
    public function __construct(
        private RefundService $service,
    ) {
    }

    public function handle(RefundPoliciesQuery|Query $query): array
    {
        /** @var RefundPoliciesQuery $query */
        return $this->service->policies($query->after);
    }
}
