<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\RefundService;

final readonly class ConfirmedRefundReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private RefundService $service,
    ) {
    }

    public function handle(ConfirmedRefundReviewQuery|Query $query): array
    {
        /** @var ConfirmedRefundReviewQuery $query */
        return $this->service->confirmed($query->token);
    }
}
