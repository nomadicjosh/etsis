<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\TuitionService;

final readonly class TuitionBillsQueryHandler implements QueryHandler
{
    public function __construct(
        private TuitionService $service,
    ) {
    }

    public function handle(TuitionBillsQuery|Query $query): array
    {
        /** @var TuitionBillsQuery $query */
        return $this->service->bills($query->pending, $query->mode, $query->after);
    }
}
