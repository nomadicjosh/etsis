<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class PaymentPlanRequestsQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(PaymentPlanRequestsQuery|Query $query): array
    {
        /** @var PaymentPlanRequestsQuery $q */
        $q = $query;
        return $this->plans->requests($q->after);
    }
}
