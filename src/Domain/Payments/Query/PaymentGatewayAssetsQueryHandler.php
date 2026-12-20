<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\GatewaySetup;

final readonly class PaymentGatewayAssetsQueryHandler implements QueryHandler
{
    public function __construct(
        private GatewaySetup $setup,
    ) {
    }

    public function handle(PaymentGatewayAssetsQuery|Query $query): array
    {
        /** @var PaymentGatewayAssetsQuery $q */
        $q = $query;
        return $this->setup->assets($q->currency, $q->after);
    }
}
