<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\RefundService;

final readonly class RefundPolicyQueryHandler implements QueryHandler
{
    public function __construct(
        private RefundService $service,
    ) {
    }

    public function handle(RefundPolicyQuery|Query $query): array
    {
        /** @var RefundPolicyQuery $query */
        return $this->service->policy($query->id);
    }
}
