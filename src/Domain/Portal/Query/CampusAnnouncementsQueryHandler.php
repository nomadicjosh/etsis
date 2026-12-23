<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusAnnouncementService;

final readonly class CampusAnnouncementsQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusAnnouncementService $service,
    ) {
    }

    public function handle(CampusAnnouncementsQuery|Query $query): array
    {
        /** @var CampusAnnouncementsQuery $query */
        return $this->service->page($query->unreadOnly, $query->after);
    }
}
