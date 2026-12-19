<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\ReportingHierarchyService;

final readonly class ReportingHierarchyQueryHandler implements QueryHandler
{
    public function __construct(private ReportingHierarchyService $hierarchy)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ReportingHierarchyQuery|Query $query): array
    {
        /** @var ReportingHierarchyQuery $query */
        return $this->hierarchy->show($query->group);
    }
}
