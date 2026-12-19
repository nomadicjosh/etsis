<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class OwnAccountOverviewQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(OwnAccountOverviewQuery|Query $query): array
    {
        return $this->campus->accountOverview();
    }
}
