<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementAdjustmentService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class CommittedRequirementAdjustmentQueryHandler implements QueryHandler
{
    public function __construct(private RequirementAdjustmentService $adjustments)
    {
    }

    public function handle(CommittedRequirementAdjustmentQuery|Query $query): array
    {
        /** @var CommittedRequirementAdjustmentQuery $query */
        return $this->adjustments->committed($query->student, $query->assignment, $query->token, $query->specialization);
    }
}
