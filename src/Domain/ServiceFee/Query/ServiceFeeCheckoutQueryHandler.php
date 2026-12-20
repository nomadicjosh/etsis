<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\ServiceFee\Service\ServiceFeeCheckout;

final readonly class ServiceFeeCheckoutQueryHandler implements QueryHandler
{
    public function __construct(
        private ServiceFeeCheckout $service,
    ) {
    }

    public function handle(ServiceFeeCheckoutQuery|Query $query): array
    {
        /** @var ServiceFeeCheckoutQuery $query */
        return $this->service->checkoutPage($query->fee);
    }
}
