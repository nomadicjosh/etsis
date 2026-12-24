<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;

/** A PDF of a staff runtime degree audit test, marked as a test and never kept. */
final readonly class DegreeAuditTrialDocumentQuery implements Query
{
    public function __construct(
        public DegreeRequirementsDraftTrialQuery|DegreeRequirementsPublicationTrialQuery $trial,
    ) {
    }
}
