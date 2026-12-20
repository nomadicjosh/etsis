<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\ServiceFee\Service\ServiceFeeService;

final readonly class ServiceFeeReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private ServiceFeeService $service,
    ) {
    }

    public function handle(ServiceFeeReceiptQuery|Query $query): array
    {
        /** @var ServiceFeeReceiptQuery $query */
        return $this->service->findReceipt($query->fee, $query->operation);
    }
}
