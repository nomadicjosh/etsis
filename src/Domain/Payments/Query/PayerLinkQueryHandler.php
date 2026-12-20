<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\PayerLinkService;

final readonly class PayerLinkQueryHandler implements QueryHandler
{
    public function __construct(
        private PayerLinkService $links,
    ) {
    }

    public function handle(PayerLinkQuery|Query $query): array
    {
        /** @var PayerLinkQuery $q */
        $q = $query;
        return $this->links->view($q->account);
    }
}
