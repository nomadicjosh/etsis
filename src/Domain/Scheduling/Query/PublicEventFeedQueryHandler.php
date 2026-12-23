<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\PublicEventService;

final readonly class PublicEventFeedQueryHandler implements QueryHandler
{
    public function __construct(
        private PublicEventService $service,
    ) {
    }

    public function handle(PublicEventFeedQuery|Query $query): array
    {
        /** @var PublicEventFeedQuery $query */
        return $this->service->calendarFeed();
    }
}
