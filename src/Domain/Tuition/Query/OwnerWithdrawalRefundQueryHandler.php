<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\RefundService;

final readonly class OwnerWithdrawalRefundQueryHandler implements QueryHandler
{
    public function __construct(
        private RefundService $service,
    ) {
    }

    public function handle(OwnerWithdrawalRefundQuery|Query $query): array
    {
        /** @var OwnerWithdrawalRefundQuery $query */
        return $this->service->ownerWithdrawal($query->operation);
    }
}
