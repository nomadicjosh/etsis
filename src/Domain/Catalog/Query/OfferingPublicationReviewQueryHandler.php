<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\OfferingService;

final readonly class OfferingPublicationReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private OfferingService $offerings,
    ) {
    }

    public function handle(OfferingPublicationReviewQuery|Query $query): array
    {
        /** @var OfferingPublicationReviewQuery $query */
        return $this->offerings->reviewPublication($query->operation, $query->versions, $query->reason, $query->dates);
    }
}
