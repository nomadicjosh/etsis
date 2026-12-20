<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\TuitionService;

final readonly class TuitionBillReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private TuitionService $service,
    ) {
    }

    public function handle(TuitionBillReceiptQuery|Query $query): ?array
    {
        /** @var TuitionBillReceiptQuery $query */
        return $this->service->billReceipt($query->bill, $query->operation, $query->compare);
    }
}
