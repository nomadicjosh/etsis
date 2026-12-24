<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistOfferWindowService;

final readonly class WaitlistOfferWindowsQueryHandler implements QueryHandler
{
    public function __construct(
        private WaitlistOfferWindowService $windows,
    ) {
    }

    public function handle(WaitlistOfferWindowsQuery|Query $query): array
    {
        /** @var WaitlistOfferWindowsQuery $query */
        return $this->windows->show($query->term);
    }
}
