<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\PrerequisitePermissionService;

final readonly class PrerequisitePermissionQueryHandler implements QueryHandler
{
    public function __construct(private PrerequisitePermissionService $permissions)
    {
    }

    public function handle(PrerequisitePermissionQuery|Query $query): array
    {
        /** @var PrerequisitePermissionQuery $query */
        return $this->permissions->view(
            $query->student,
            $query->pursuit,
            $query->section,
        );
    }
}
