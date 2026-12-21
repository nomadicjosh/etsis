<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementAdjustmentService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class RequirementAdjustmentRoutingQueryHandler implements QueryHandler
{
    public function __construct(private RequirementAdjustmentService $adjustments)
    {
    }

    public function handle(RequirementAdjustmentRoutingQuery|Query $query): array
    {
        /** @var RequirementAdjustmentRoutingQuery $query */
        return $this->adjustments->routing($query->student, $query->assignment);
    }
}
