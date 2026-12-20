<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\RefundService;

final readonly class RefundCaseReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private RefundService $service,
    ) {
    }

    public function handle(RefundCaseReviewQuery|Query $query): array
    {
        /** @var RefundCaseReviewQuery $query */
        return $this->service->reviewCase(
            $query->id,
            $query->version,
            $query->action,
            $query->lines,
            $query->reason,
        );
    }
}
