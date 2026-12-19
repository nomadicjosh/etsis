<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\PortalPaymentService;

final readonly class PortalCheckoutQueryHandler implements QueryHandler
{
    public function __construct(
        private PortalPaymentService $payments,
    ) {
    }

    public function handle(PortalCheckoutQuery|Query $query): string
    {
        /** @var PortalCheckoutQuery $query */
        return $this->payments->checkoutUrl($query->account, $query->payment);
    }
}
