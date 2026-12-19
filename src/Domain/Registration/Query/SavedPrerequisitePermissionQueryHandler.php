<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\PrerequisitePermissionService;

final readonly class SavedPrerequisitePermissionQueryHandler implements QueryHandler
{
    public function __construct(private PrerequisitePermissionService $permissions)
    {
    }

    public function handle(SavedPrerequisitePermissionQuery|Query $query): array
    {
        /** @var SavedPrerequisitePermissionQuery $query */
        return $this->permissions->savedDecision(
            $query->student,
            $query->pursuit,
            $query->section,
            $query->operation,
        );
    }
}
