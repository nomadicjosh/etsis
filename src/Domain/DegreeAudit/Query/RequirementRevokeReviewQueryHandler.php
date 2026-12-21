<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementAdjustmentService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class RequirementRevokeReviewQueryHandler implements QueryHandler
{
    public function __construct(private RequirementAdjustmentService $adjustments)
    {
    }

    public function handle(RequirementRevokeReviewQuery|Query $query): array
    {
        /** @var RequirementRevokeReviewQuery $query */
        return $this->adjustments->reviewRevoke(
            $query->student,
            $query->assignment,
            $query->adjustment,
            $query->reason,
            $query->specialization,
        );
    }
}
