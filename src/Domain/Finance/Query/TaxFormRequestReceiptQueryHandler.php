<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\TaxFormRequestService;

final readonly class TaxFormRequestReceiptQueryHandler implements QueryHandler
{
    public function __construct(private TaxFormRequestService $requests)
    {
    }

    public function handle(TaxFormRequestReceiptQuery|Query $query): ?array
    {
        /** @var TaxFormRequestReceiptQuery $query */
        return $this->requests->receipt($query->id, $query->student);
    }
}
