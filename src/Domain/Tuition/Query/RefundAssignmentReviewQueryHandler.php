<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\RefundService;

final readonly class RefundAssignmentReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private RefundService $service,
    ) {
    }

    public function handle(RefundAssignmentReviewQuery|Query $query): array
    {
        /** @var RefundAssignmentReviewQuery $query */
        return $this->service->reviewAssignment(
            $query->scope,
            $query->scopeId,
            $query->mode,
            $query->policy,
            $query->version,
            $query->reason,
        );
    }
}
