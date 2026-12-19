<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\PrerequisitePermissionService;

final readonly class PrerequisitePermissionHistoryQueryHandler implements QueryHandler
{
    public function __construct(private PrerequisitePermissionService $permissions)
    {
    }

    public function handle(PrerequisitePermissionHistoryQuery|Query $query): array
    {
        /** @var PrerequisitePermissionHistoryQuery $query */
        return $this->permissions->timeline(
            $query->student,
            $query->pursuit,
            $query->section,
            $query->cursor,
        );
    }
}
