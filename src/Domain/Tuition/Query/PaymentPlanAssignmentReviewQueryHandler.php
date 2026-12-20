<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class PaymentPlanAssignmentReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(PaymentPlanAssignmentReviewQuery|Query $query): array
    {
        /** @var PaymentPlanAssignmentReviewQuery $q */
        $q = $query;
        return $this->plans->reviewAssignment($q->schedule, $q->template, $q->version, $q->reason);
    }
}
