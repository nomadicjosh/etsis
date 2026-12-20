<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\GatewaySetup;

final readonly class StagedPaymentGatewaySetupReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private GatewaySetup $setup,
    ) {
    }

    public function handle(StagedPaymentGatewaySetupReviewQuery|Query $query): array
    {
        /** @var StagedPaymentGatewaySetupReviewQuery $q */
        $q = $query;
        return $this->setup->staged($q->review);
    }
}
