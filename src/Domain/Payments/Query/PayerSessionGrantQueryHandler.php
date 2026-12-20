<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\PayerSessionService;

final readonly class PayerSessionGrantQueryHandler implements QueryHandler
{
    public function __construct(
        private PayerSessionService $sessions,
    ) {
    }

    public function handle(PayerSessionGrantQuery|Query $query): string
    {
        /** @var PayerSessionGrantQuery $q */
        $q = $query;
        return $this->sessions->exchange($q->token);
    }
}
