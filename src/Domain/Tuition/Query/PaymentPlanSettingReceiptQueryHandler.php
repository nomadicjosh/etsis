<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class PaymentPlanSettingReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(PaymentPlanSettingReceiptQuery|Query $query): ?array
    {
        /** @var PaymentPlanSettingReceiptQuery $q */
        $q = $query;
        return $this->plans->settingReceipt($q->operation, $q->schedule);
    }
}
