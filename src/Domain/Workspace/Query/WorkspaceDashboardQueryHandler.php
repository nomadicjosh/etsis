<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Workspace\Service\WorkspaceService;

final readonly class WorkspaceDashboardQueryHandler implements QueryHandler
{
    public function __construct(
        private WorkspaceService $workspace,
    ) {
    }

    public function handle(WorkspaceDashboardQuery|Query $query): array
    {
        /** @var WorkspaceDashboardQuery $query */
        return $this->workspace->dashboard();
    }
}
