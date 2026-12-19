<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class CampusPublicDataQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(CampusPublicDataQuery|Query $query): array
    {
        /** @var CampusPublicDataQuery $query */
        return $this->campus->publicData($query->includeTerm);
    }
}
