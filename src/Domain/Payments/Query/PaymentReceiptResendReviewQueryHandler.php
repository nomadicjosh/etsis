<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\PaymentReceiptService;

final readonly class PaymentReceiptResendReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentReceiptService $receipts,
    ) {
    }

    public function handle(PaymentReceiptResendReviewQuery|Query $query): array
    {
        /** @var PaymentReceiptResendReviewQuery $q */
        $q = $query;
        return $this->receipts->reviewResend($q->receipt, $q->version, $q->reason);
    }
}
