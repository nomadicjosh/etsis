<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\PayerSessionService;

final readonly class PayerCheckoutQueryHandler implements QueryHandler
{
    public function __construct(
        private PayerSessionService $sessions,
    ) {
    }

    public function handle(PayerCheckoutQuery|Query $query): string
    {
        /** @var PayerCheckoutQuery $q */
        $q = $query;
        return $this->sessions->checkoutUrl($q->cookie);
    }
}
