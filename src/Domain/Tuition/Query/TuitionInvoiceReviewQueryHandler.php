<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\TuitionService;

final readonly class TuitionInvoiceReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private TuitionService $service,
    ) {
    }

    public function handle(TuitionInvoiceReviewQuery|Query $query): array
    {
        /** @var TuitionInvoiceReviewQuery $query */
        return $this->service->reviewInvoice(
            $query->bill,
            $query->version,
            $query->lines,
            $query->dueOn,
            $query->reason,
        );
    }
}
