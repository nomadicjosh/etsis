<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\RefundService;

final readonly class RefundCaseQueryHandler implements QueryHandler
{
    public function __construct(
        private RefundService $service,
    ) {
    }

    public function handle(RefundCaseQuery|Query $query): array
    {
        /** @var RefundCaseQuery $query */
        return $this->service->case($query->id, $query->mode);
    }
}
