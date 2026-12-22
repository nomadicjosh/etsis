<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Workspace\Service\WorkspaceService;

final readonly class WorkspaceMeQueryHandler implements QueryHandler
{
    public function __construct(
        private WorkspaceService $workspace,
    ) {
    }

    public function handle(WorkspaceMeQuery|Query $query): array
    {
        /** @var WorkspaceMeQuery $query */
        return $this->workspace->me();
    }
}
