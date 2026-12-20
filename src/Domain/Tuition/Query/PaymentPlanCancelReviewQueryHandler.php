<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class PaymentPlanCancelReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(PaymentPlanCancelReviewQuery|Query $query): array
    {
        /** @var PaymentPlanCancelReviewQuery $q */
        $q = $query;
        return $this->plans->reviewCancel($q->bill, $q->version, $q->reason);
    }
}
