<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\ServiceFee\Service\ServiceFeeService;

final readonly class ServiceFeeDecisionReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private ServiceFeeService $service,
    ) {
    }

    public function handle(ServiceFeeDecisionReceiptQuery|Query $query): array
    {
        /** @var ServiceFeeDecisionReceiptQuery $query */
        return $this->service->receipt(
            $query->fee,
            $query->operation,
            $query->action,
            $query->details,
            $query->reason,
            $query->revision,
            $query->token,
        );
    }
}
