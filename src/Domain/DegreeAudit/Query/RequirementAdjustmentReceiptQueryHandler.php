<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementAdjustmentService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class RequirementAdjustmentReceiptQueryHandler implements QueryHandler
{
    public function __construct(private RequirementAdjustmentService $adjustments)
    {
    }

    public function handle(RequirementAdjustmentReceiptQuery|Query $query): ?array
    {
        /** @var RequirementAdjustmentReceiptQuery $query */
        return $this->adjustments->receipt($query->student, $query->assignment, $query->operation, $query->specialization);
    }
}
