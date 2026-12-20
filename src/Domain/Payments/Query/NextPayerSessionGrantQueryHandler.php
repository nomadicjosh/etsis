<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\PayerSessionService;

final readonly class NextPayerSessionGrantQueryHandler implements QueryHandler
{
    public function __construct(
        private PayerSessionService $sessions,
    ) {
    }

    public function handle(NextPayerSessionGrantQuery|Query $query): string
    {
        /** @var NextPayerSessionGrantQuery $q */
        $q = $query;
        return $this->sessions->next($q->cookie);
    }
}
