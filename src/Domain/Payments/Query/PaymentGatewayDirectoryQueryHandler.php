<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\GatewaySetup;

final readonly class PaymentGatewayDirectoryQueryHandler implements QueryHandler
{
    public function __construct(
        private GatewaySetup $setup,
    ) {
    }

    public function handle(PaymentGatewayDirectoryQuery|Query $query): array
    {
        /** @var PaymentGatewayDirectoryQuery $q */
        $q = $query;
        return $this->setup->directory($q->kind, $q->after);
    }
}
