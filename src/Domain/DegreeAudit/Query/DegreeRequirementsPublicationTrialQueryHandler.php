<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeAuditTrialService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class DegreeRequirementsPublicationTrialQueryHandler implements QueryHandler
{
    public function __construct(private DegreeAuditTrialService $trials)
    {
    }

    public function handle(DegreeRequirementsPublicationTrialQuery|Query $query): array
    {
        /** @var DegreeRequirementsPublicationTrialQuery $query */
        return $this->trials->testPublication(
            $query->template,
            $query->version,
            $query->student,
            $query->assignment,
            companions: $query->companions,
            sharing: $query->sharing,
            includeExceptions: $query->includeExceptions,
        );
    }
}
