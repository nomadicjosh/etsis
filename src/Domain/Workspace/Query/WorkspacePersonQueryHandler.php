<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Workspace\Service\WorkspaceService;

final readonly class WorkspacePersonQueryHandler implements QueryHandler
{
    public function __construct(
        private WorkspaceService $workspace,
    ) {
    }

    public function handle(WorkspacePersonQuery|Query $query): array
    {
        /** @var WorkspacePersonQuery $query */
        return $this->workspace->person($query->id);
    }
}
