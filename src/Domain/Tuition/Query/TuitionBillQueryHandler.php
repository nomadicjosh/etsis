<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\TuitionService;

final readonly class TuitionBillQueryHandler implements QueryHandler
{
    public function __construct(
        private TuitionService $service,
    ) {
    }

    public function handle(TuitionBillQuery|Query $query): array
    {
        /** @var TuitionBillQuery $query */
        return $this->service->bill($query->bill, $query->mode, $query->invoiceAfter);
    }
}
