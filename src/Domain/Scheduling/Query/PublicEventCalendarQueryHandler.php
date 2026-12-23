<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\PublicEventService;

final readonly class PublicEventCalendarQueryHandler implements QueryHandler
{
    public function __construct(
        private PublicEventService $service,
    ) {
    }

    public function handle(PublicEventCalendarQuery|Query $query): array
    {
        /** @var PublicEventCalendarQuery $query */
        return $this->service->calendar($query->date, $query->view, $query->search);
    }
}
