<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistOfferWindowService;

final readonly class WaitlistOfferWindowsReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private WaitlistOfferWindowService $windows,
    ) {
    }

    public function handle(WaitlistOfferWindowsReceiptQuery|Query $query): array
    {
        /** @var WaitlistOfferWindowsReceiptQuery $query */
        return $this->windows->receipt($query->term, $query->publication, $query->compare);
    }
}
