<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Workspace\Service\WorkspaceService;

final readonly class WorkspaceCapabilitiesQueryHandler implements QueryHandler
{
    public function __construct(
        private WorkspaceService $workspace,
    ) {
    }

    public function handle(WorkspaceCapabilitiesQuery|Query $query): array
    {
        /** @var WorkspaceCapabilitiesQuery $query */
        return $this->workspace->capabilities();
    }
}
