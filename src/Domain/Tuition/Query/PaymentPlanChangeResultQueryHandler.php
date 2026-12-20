<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class PaymentPlanChangeResultQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(PaymentPlanChangeResultQuery|Query $query): array
    {
        /** @var PaymentPlanChangeResultQuery $q */
        $q = $query;
        return $this->plans->confirmed($q->token);
    }
}
