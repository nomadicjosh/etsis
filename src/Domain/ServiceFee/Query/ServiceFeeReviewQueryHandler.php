<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\ServiceFee\Service\ServiceFeeService;

final readonly class ServiceFeeReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private ServiceFeeService $service,
    ) {
    }

    public function handle(ServiceFeeReviewQuery|Query $query): array
    {
        /** @var ServiceFeeReviewQuery $query */
        return $this->service->review($query->fee, $query->action, $query->details, $query->reason);
    }
}
