<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class PaymentPlanAssignmentQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(PaymentPlanAssignmentQuery|Query $query): array
    {
        /** @var PaymentPlanAssignmentQuery $q */
        $q = $query;
        return $this->plans->assignment($q->schedule);
    }
}
