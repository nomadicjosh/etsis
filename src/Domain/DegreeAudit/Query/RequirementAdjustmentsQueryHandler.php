<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementAdjustmentService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class RequirementAdjustmentsQueryHandler implements QueryHandler
{
    public function __construct(private RequirementAdjustmentService $adjustments)
    {
    }

    public function handle(RequirementAdjustmentsQuery|Query $query): array
    {
        /** @var RequirementAdjustmentsQuery $query */
        return $this->adjustments->view($query->student, $query->assignment, $query->specialization);
    }
}
