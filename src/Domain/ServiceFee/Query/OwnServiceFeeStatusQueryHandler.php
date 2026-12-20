<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\ServiceFee\Service\ServiceFeeCheckout;

final readonly class OwnServiceFeeStatusQueryHandler implements QueryHandler
{
    public function __construct(
        private ServiceFeeCheckout $service,
    ) {
    }

    public function handle(OwnServiceFeeStatusQuery|Query $query): array
    {
        /** @var OwnServiceFeeStatusQuery $query */
        return $this->service->status($query->fee);
    }
}
