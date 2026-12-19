<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class PublicNewsQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(PublicNewsQuery|Query $query): array
    {
        /** @var PublicNewsQuery $query */
        return $this->campus->news(false, $query->after);
    }
}
