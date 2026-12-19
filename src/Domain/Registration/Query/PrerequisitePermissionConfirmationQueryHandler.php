<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\PrerequisitePermissionService;

final readonly class PrerequisitePermissionConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private PrerequisitePermissionService $permissions)
    {
    }

    public function handle(PrerequisitePermissionConfirmationQuery|Query $query): array
    {
        /** @var PrerequisitePermissionConfirmationQuery $query */
        return $this->permissions->confirmation(
            $query->student,
            $query->pursuit,
            $query->section,
            $query->stream,
            $query->operation,
            $query->approval,
            $query->revision,
            $query->reason,
            $query->reviewToken,
        );
    }
}
