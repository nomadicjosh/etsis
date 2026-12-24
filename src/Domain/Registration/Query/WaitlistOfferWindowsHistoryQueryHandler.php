<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistOfferWindowService;

final readonly class WaitlistOfferWindowsHistoryQueryHandler implements QueryHandler
{
    public function __construct(
        private WaitlistOfferWindowService $windows,
    ) {
    }

    public function handle(WaitlistOfferWindowsHistoryQuery|Query $query): array
    {
        /** @var WaitlistOfferWindowsHistoryQuery $query */
        return $this->windows->page($query->term, $query->cursor);
    }
}
