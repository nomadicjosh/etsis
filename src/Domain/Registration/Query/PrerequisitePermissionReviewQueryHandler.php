<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\PrerequisitePermissionService;

final readonly class PrerequisitePermissionReviewQueryHandler implements QueryHandler
{
    public function __construct(private PrerequisitePermissionService $permissions)
    {
    }

    public function handle(PrerequisitePermissionReviewQuery|Query $query): array
    {
        /** @var PrerequisitePermissionReviewQuery $query */
        return $this->permissions->review(
            $query->student,
            $query->pursuit,
            $query->section,
            $query->expiresAt,
            $query->revision,
            $query->reason,
        );
    }
}
