<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\RefundService;

final readonly class RefundAssignmentQueryHandler implements QueryHandler
{
    public function __construct(
        private RefundService $service,
    ) {
    }

    public function handle(RefundAssignmentQuery|Query $query): array
    {
        /** @var RefundAssignmentQuery $query */
        return $this->service->assignment($query->scope, $query->scopeId);
    }
}
