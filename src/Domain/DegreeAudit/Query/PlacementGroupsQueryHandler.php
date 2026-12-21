<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementAdjustmentService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class PlacementGroupsQueryHandler implements QueryHandler
{
    public function __construct(private RequirementAdjustmentService $adjustments)
    {
    }

    public function handle(PlacementGroupsQuery|Query $query): array
    {
        /** @var PlacementGroupsQuery $query */
        return $this->adjustments->placementGroups(
            $query->student,
            $query->assignment,
            $query->course,
            $query->version,
            $query->specialization,
        );
    }
}
