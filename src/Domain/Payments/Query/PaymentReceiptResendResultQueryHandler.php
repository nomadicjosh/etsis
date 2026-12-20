<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\PaymentReceiptService;

final readonly class PaymentReceiptResendResultQueryHandler implements QueryHandler
{
    public function __construct(
        private PaymentReceiptService $receipts,
    ) {
    }

    public function handle(PaymentReceiptResendResultQuery|Query $query): array
    {
        /** @var PaymentReceiptResendResultQuery $q */
        $q = $query;
        return $this->receipts->resent($q->token);
    }
}
