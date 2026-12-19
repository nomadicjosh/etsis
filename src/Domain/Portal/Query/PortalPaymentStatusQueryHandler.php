<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\PortalPaymentService;

/** Each read rechecks that the signed-in owner holds the account. */
final readonly class PortalPaymentStatusQueryHandler implements QueryHandler
{
    public function __construct(
        private PortalPaymentService $payments,
    ) {
    }

    public function handle(PortalPaymentStatusQuery|Query $query): array
    {
        /** @var PortalPaymentStatusQuery $query */
        if ($query->account === null) {
            return ['enabled' => $this->payments->enabled(), 'methods' => [], 'pending' => null,
                'available_minor' => null];
        }
        $methods = $this->payments->methods($query->account);
        return [
            'enabled' => $methods !== [],
            'methods' => $methods,
            'pending' => $this->payments->pending($query->account),
            'available_minor' => $this->payments->available($query->account),
        ];
    }
}
