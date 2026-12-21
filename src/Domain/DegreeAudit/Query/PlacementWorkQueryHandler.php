<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementAdjustmentService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class PlacementWorkQueryHandler implements QueryHandler
{
    public function __construct(private RequirementAdjustmentService $adjustments)
    {
    }

    public function handle(PlacementWorkQuery|Query $query): array
    {
        /** @var PlacementWorkQuery $query */
        return $this->adjustments->placementWork($query->student, $query->assignment, $query->course, $query->specialization);
    }
}
