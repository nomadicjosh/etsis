<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class PaymentPlanTemplateReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(PaymentPlanTemplateReviewQuery|Query $query): array
    {
        /** @var PaymentPlanTemplateReviewQuery $q */
        $q = $query;
        return $this->plans->reviewTemplate($q->id, $q->version, $q->definition, $q->reason);
    }
}
