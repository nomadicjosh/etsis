<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementAdjustmentService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class RequirementAdjustmentHistoryQueryHandler implements QueryHandler
{
    public function __construct(private RequirementAdjustmentService $adjustments)
    {
    }

    public function handle(RequirementAdjustmentHistoryQuery|Query $query): array
    {
        /** @var RequirementAdjustmentHistoryQuery $query */
        return $this->adjustments->history($query->student, $query->assignment, $query->cursor, $query->specialization);
    }
}
