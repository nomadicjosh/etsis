<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Workspace\Service\WorkspaceService;

final readonly class WorkspaceRecordsQueryHandler implements QueryHandler
{
    public function __construct(
        private WorkspaceService $workspace,
    ) {
    }

    public function handle(WorkspaceRecordsQuery|Query $query): array
    {
        /** @var WorkspaceRecordsQuery $query */
        return $this->workspace->records($query->dataset, $query->search, $query->after);
    }
}
