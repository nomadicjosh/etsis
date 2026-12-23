<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\PublicEventService;

final readonly class PublishedPublicEventQueryHandler implements QueryHandler
{
    public function __construct(
        private PublicEventService $service,
    ) {
    }

    public function handle(PublishedPublicEventQuery|Query $query): array
    {
        /** @var PublishedPublicEventQuery $query */
        return $this->service->published($query->booking, $query->reviewToken);
    }
}
