<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\ServiceFee\Service\ServiceFeeService;

final readonly class PersonServiceFeeReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private ServiceFeeService $service,
    ) {
    }

    public function handle(PersonServiceFeeReceiptQuery|Query $query): array
    {
        /** @var PersonServiceFeeReceiptQuery $query */
        return $this->service->findPersonReceipt($query->person, $query->operation);
    }
}
