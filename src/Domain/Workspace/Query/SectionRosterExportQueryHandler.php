<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Workspace\Service\OperationsService;

final readonly class SectionRosterExportQueryHandler implements QueryHandler
{
    public function __construct(
        private OperationsService $operations,
    ) {
    }

    public function handle(SectionRosterExportQuery|Query $query): array
    {
        /** @var SectionRosterExportQuery $query */
        return $this->operations->rosterExport(
            $query->section,
            $query->revision,
            $query->after,
            $query->search,
            $query->gradeStatus,
        );
    }
}
