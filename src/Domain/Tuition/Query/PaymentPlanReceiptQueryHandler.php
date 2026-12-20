<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class PaymentPlanReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(PaymentPlanReceiptQuery|Query $query): ?array
    {
        /** @var PaymentPlanReceiptQuery $q */
        $q = $query;
        return $this->plans->receipt($q->bill, $q->operation, $q->mode, $q->expected);
    }
}
