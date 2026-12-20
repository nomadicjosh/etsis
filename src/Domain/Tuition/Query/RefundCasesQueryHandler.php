<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\RefundService;

final readonly class RefundCasesQueryHandler implements QueryHandler
{
    public function __construct(
        private RefundService $service,
    ) {
    }

    public function handle(RefundCasesQuery|Query $query): array
    {
        /** @var RefundCasesQuery $query */
        return $this->service->cases($query->after, $query->bill, $query->mode);
    }
}
