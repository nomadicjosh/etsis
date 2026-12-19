<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class CampusNewsQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(CampusNewsQuery|Query $query): array
    {
        /** @var CampusNewsQuery $query */
        return $this->campus->campusNews($query->after, $query->expectedPerson);
    }
}
