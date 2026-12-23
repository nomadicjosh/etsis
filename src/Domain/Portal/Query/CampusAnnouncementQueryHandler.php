<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusAnnouncementService;

final readonly class CampusAnnouncementQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusAnnouncementService $service,
    ) {
    }

    public function handle(CampusAnnouncementQuery|Query $query): array
    {
        /** @var CampusAnnouncementQuery $query */
        return $this->service->detail($query->id);
    }
}
