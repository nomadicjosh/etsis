<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\TuitionService;

final readonly class TuitionInvoiceQueryHandler implements QueryHandler
{
    public function __construct(
        private TuitionService $service,
    ) {
    }

    public function handle(TuitionInvoiceQuery|Query $query): array
    {
        /** @var TuitionInvoiceQuery $query */
        return $this->service->invoice($query->invoice, $query->mode);
    }
}
