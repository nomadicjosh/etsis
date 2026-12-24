<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistOfferWindowService;

final readonly class WaitlistOfferWindowsPublicationQueryHandler implements QueryHandler
{
    public function __construct(
        private WaitlistOfferWindowService $windows,
    ) {
    }

    public function handle(WaitlistOfferWindowsPublicationQuery|Query $query): array
    {
        /** @var WaitlistOfferWindowsPublicationQuery $query */
        return $this->windows->published($query->term, $query->reviewToken);
    }
}
