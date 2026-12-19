<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class CampusProgramsQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(CampusProgramsQuery|Query $query): array
    {
        /** @var CampusProgramsQuery $query */
        return $this->campus->programs($query->search, $query->after);
    }
}
