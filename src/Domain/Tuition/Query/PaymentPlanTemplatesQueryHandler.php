<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class PaymentPlanTemplatesQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(PaymentPlanTemplatesQuery|Query $query): array
    {
        /** @var PaymentPlanTemplatesQuery $q */
        $q = $query;
        return $this->plans->templates($q->after);
    }
}
