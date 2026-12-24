<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeProgressService;
use Domain\DegreeAudit\ValueObject\DegreeAuditReport;

final readonly class SpecializationProgressQueryHandler implements QueryHandler
{
    public function __construct(private DegreeProgressService $service)
    {
    }

    public function handle(SpecializationProgressQuery|Query $query): array
    {
        /** @var SpecializationProgressQuery $query */
        // The readable report is derived from the same evaluated result; nothing is recalculated.
        return DegreeAuditReport::attachToReview(
            $this->service->specialization($query->student, $query->assignment, $query->specialization),
        );
    }
}
