<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class OwnApplicationsQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(OwnApplicationsQuery|Query $query): array
    {
        /** @var OwnApplicationsQuery $query */
        return $this->campus->applications($query->expectedPerson, $query->after, $query->application);
    }
}
