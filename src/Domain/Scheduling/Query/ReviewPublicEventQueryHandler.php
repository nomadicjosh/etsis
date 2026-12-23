<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\PublicEventService;

final readonly class ReviewPublicEventQueryHandler implements QueryHandler
{
    public function __construct(
        private PublicEventService $service,
    ) {
    }

    public function handle(ReviewPublicEventQuery|Query $query): array
    {
        /** @var ReviewPublicEventQuery $query */
        return $this->service->review($query->booking, $query->title, $query->description);
    }
}
