<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\GatewaySetup;

final readonly class PaymentGatewayRoutingQueryHandler implements QueryHandler
{
    public function __construct(
        private GatewaySetup $setup,
    ) {
    }

    public function handle(PaymentGatewayRoutingQuery|Query $query): array
    {
        /** @var PaymentGatewayRoutingQuery $q */
        $q = $query;
        return $this->setup->routing($q->purpose, $q->currency);
    }
}
