<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistOfferWindowService;

final readonly class WaitlistOfferWindowsReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private WaitlistOfferWindowService $windows,
    ) {
    }

    public function handle(WaitlistOfferWindowsReviewQuery|Query $query): array
    {
        /** @var WaitlistOfferWindowsReviewQuery $query */
        return $this->windows->review($query->term, $query->steps, $query->version, $query->reason);
    }
}
