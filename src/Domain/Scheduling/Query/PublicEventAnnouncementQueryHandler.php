<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\PublicEventService;

final readonly class PublicEventAnnouncementQueryHandler implements QueryHandler
{
    public function __construct(
        private PublicEventService $service,
    ) {
    }

    public function handle(PublicEventAnnouncementQuery|Query $query): array
    {
        /** @var PublicEventAnnouncementQuery $query */
        return $this->service->announcement($query->booking);
    }
}
