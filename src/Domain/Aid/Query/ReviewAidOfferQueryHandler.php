<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AidService;

final readonly class ReviewAidOfferQueryHandler implements QueryHandler
{
    public function __construct(private AidService $service)
    {
    }

    public function handle(ReviewAidOfferQuery|Query $query): array
    {
        /** @var ReviewAidOfferQuery $q */
        $q = $query;
        return $this->service->reviewOffer($q->account, $q->input, $q->reason);
    }
}
