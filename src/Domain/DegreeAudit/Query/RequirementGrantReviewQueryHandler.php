<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementAdjustmentService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class RequirementGrantReviewQueryHandler implements QueryHandler
{
    public function __construct(private RequirementAdjustmentService $adjustments)
    {
    }

    public function handle(RequirementGrantReviewQuery|Query $query): array
    {
        /** @var RequirementGrantReviewQuery $query */
        return $this->adjustments->reviewGrant(
            $query->student,
            $query->assignment,
            $query->definition,
            $query->reason,
            $query->specialization,
        );
    }
}
