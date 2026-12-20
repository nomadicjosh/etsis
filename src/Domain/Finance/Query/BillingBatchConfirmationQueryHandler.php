<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\BillingBatchService;

final readonly class BillingBatchConfirmationQueryHandler implements QueryHandler
{
    public function __construct(
        private BillingBatchService $batches,
    ) {
    }

    public function handle(BillingBatchConfirmationQuery|Query $query): array
    {
        /** @var BillingBatchConfirmationQuery $query */
        return $this->batches->confirmed($query->token);
    }
}
