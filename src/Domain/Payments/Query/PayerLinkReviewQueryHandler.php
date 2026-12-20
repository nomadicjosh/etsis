<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\PayerLinkService;

final readonly class PayerLinkReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private PayerLinkService $links,
    ) {
    }

    public function handle(PayerLinkReviewQuery|Query $query): array
    {
        /** @var PayerLinkReviewQuery $q */
        $q = $query;
        return $this->links->review($q->account, $q->version, $q->action);
    }
}
