<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class PaymentPlanReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(PaymentPlanReviewQuery|Query $query): array
    {
        /** @var PaymentPlanReviewQuery $q */
        $q = $query;
        return $this->plans->reviewPlan(
            $q->bill,
            $q->version,
            $q->selection,
            $q->template,
            $q->installments,
            $q->reason,
            $q->request,
        );
    }
}
