<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\GatewaySetup;

final readonly class PaymentGatewaySetupResultQueryHandler implements QueryHandler
{
    public function __construct(
        private GatewaySetup $setup,
    ) {
    }

    public function handle(PaymentGatewaySetupResultQuery|Query $query): array
    {
        /** @var PaymentGatewaySetupResultQuery $q */
        $q = $query;
        return $this->setup->confirmed($q->review, $q->token);
    }
}
