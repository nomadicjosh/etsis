<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\RefundService;

final readonly class RefundPolicyReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private RefundService $service,
    ) {
    }

    public function handle(RefundPolicyReviewQuery|Query $query): array
    {
        /** @var RefundPolicyReviewQuery $query */
        return $this->service->reviewPolicy($query->id, $query->version, $query->definition, $query->reason);
    }
}
