<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementAdjustmentService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class RequirementAdjustmentPreviewQueryHandler implements QueryHandler
{
    public function __construct(private RequirementAdjustmentService $adjustments)
    {
    }

    public function handle(RequirementAdjustmentPreviewQuery|Query $query): array
    {
        /** @var RequirementAdjustmentPreviewQuery $query */
        return $this->adjustments->preview($query->student, $query->assignment, $query->specialization);
    }
}
