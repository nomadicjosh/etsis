<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\PaymentReceiptService;

final readonly class PaymentReceiptResendStatusQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentReceiptService $receipts,
    ) {
    }

    public function handle(PaymentReceiptResendStatusQuery|Query $query): array
    {
        /** @var PaymentReceiptResendStatusQuery $q */
        $q = $query;
        return $this->receipts->resendStatus($q->token);
    }
}
