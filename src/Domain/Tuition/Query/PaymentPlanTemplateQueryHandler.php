<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class PaymentPlanTemplateQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(PaymentPlanTemplateQuery|Query $query): array
    {
        /** @var PaymentPlanTemplateQuery $q */
        $q = $query;
        return $this->plans->template($q->id);
    }
}
