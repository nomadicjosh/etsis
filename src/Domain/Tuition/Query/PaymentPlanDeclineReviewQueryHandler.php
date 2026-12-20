<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class PaymentPlanDeclineReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(PaymentPlanDeclineReviewQuery|Query $query): array
    {
        /** @var PaymentPlanDeclineReviewQuery $q */
        $q = $query;
        return $this->plans->reviewDecline($q->bill, $q->request, $q->version, $q->reason);
    }
}
