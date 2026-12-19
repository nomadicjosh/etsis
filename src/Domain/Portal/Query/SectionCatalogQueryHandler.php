<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class SectionCatalogQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(SectionCatalogQuery|Query $query): array
    {
        /** @var SectionCatalogQuery $query */
        return $this->campus->catalog($query->term, $query->search, $query->after, $query->course, $query->section);
    }
}
