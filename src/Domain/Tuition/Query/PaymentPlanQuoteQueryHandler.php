<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class PaymentPlanQuoteQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(PaymentPlanQuoteQuery|Query $query): array
    {
        /** @var PaymentPlanQuoteQuery $q */
        $q = $query;
        return $this->plans->quote($q->bill, $q->selection, $q->template);
    }
}
