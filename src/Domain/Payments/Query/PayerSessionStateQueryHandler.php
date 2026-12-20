<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\PayerSessionService;

final readonly class PayerSessionStateQueryHandler implements QueryHandler
{
    public function __construct(
        private PayerSessionService $sessions,
    ) {
    }

    public function handle(PayerSessionStateQuery|Query $query): array
    {
        /** @var PayerSessionStateQuery $q */
        $q = $query;
        return $this->sessions->state($q->cookie);
    }
}
