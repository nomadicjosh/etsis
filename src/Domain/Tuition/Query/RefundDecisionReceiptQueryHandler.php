<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\RefundService;

final readonly class RefundDecisionReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private RefundService $service,
    ) {
    }

    public function handle(RefundDecisionReceiptQuery|Query $query): ?array
    {
        /** @var RefundDecisionReceiptQuery $query */
        return $this->service->decisionReceipt($query->id, $query->operation);
    }
}
