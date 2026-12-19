<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\PrerequisitePermissionService;

final readonly class PrerequisitePermissionSectionsQueryHandler implements QueryHandler
{
    public function __construct(private PrerequisitePermissionService $permissions)
    {
    }

    public function handle(PrerequisitePermissionSectionsQuery|Query $query): array
    {
        /** @var PrerequisitePermissionSectionsQuery $query */
        return $this->permissions->sections(
            $query->student,
            $query->pursuit,
            $query->search,
            $query->after,
        );
    }
}
