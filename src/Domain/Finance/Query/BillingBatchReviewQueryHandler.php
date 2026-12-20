<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\BillingBatchService;

final readonly class BillingBatchReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private BillingBatchService $batches,
    ) {
    }

    public function handle(BillingBatchReviewQuery|Query $query): array
    {
        /** @var BillingBatchReviewQuery $query */
        return $this->batches->review($query->term, $query->students, $query->reason);
    }
}
