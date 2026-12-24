<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeAuditTrialService;
use Domain\DegreeAudit\ValueObject\DegreeAuditReport;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class DegreeRequirementsPublicationTrialQueryHandler implements QueryHandler
{
    public function __construct(private DegreeAuditTrialService $trials)
    {
    }

    public function handle(DegreeRequirementsPublicationTrialQuery|Query $query): array
    {
        /** @var DegreeRequirementsPublicationTrialQuery $query */
        // The readable test report is derived from the same runtime result; nothing is recalculated or kept.
        return DegreeAuditReport::attachToReview($this->trials->testPublication(
            $query->template,
            $query->version,
            $query->student,
            $query->assignment,
            companions: $query->companions,
            sharing: $query->sharing,
            includeExceptions: $query->includeExceptions,
        ), test: true);
    }
}
