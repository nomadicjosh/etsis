<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\ServiceFee\Service\ServiceFeeService;

final readonly class ServiceFeeTimelineQueryHandler implements QueryHandler
{
    public function __construct(
        private ServiceFeeService $service,
    ) {
    }

    public function handle(ServiceFeeTimelineQuery|Query $query): array
    {
        /** @var ServiceFeeTimelineQuery $query */
        return $this->service->timeline(
            $query->fee,
            $query->channel,
            $query->before,
            $query->paymentVersion,
            $query->adjustmentVersion,
        );
    }
}
