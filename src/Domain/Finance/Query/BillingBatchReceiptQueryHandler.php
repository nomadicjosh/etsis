<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\BillingBatchService;

final readonly class BillingBatchReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private BillingBatchService $batches,
    ) {
    }

    public function handle(BillingBatchReceiptQuery|Query $query): array
    {
        /** @var BillingBatchReceiptQuery $query */
        return $this->batches->receipt($query->operation);
    }
}
