<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeAuditDocuments;
use Domain\DegreeAudit\Service\DegreeAuditTrialService;

/** Reruns the same authorized runtime test as the screen; nothing is saved or recorded. */
final readonly class DegreeAuditTrialDocumentQueryHandler implements QueryHandler
{
    public function __construct(
        private DegreeAuditTrialService $trials,
        private DegreeAuditDocuments $documents,
    ) {
    }

    public function handle(DegreeAuditTrialDocumentQuery|Query $query): string
    {
        /** @var DegreeAuditTrialDocumentQuery $query */
        $trial = $query->trial;
        $review = $trial instanceof DegreeRequirementsPublicationTrialQuery
        ? $this->trials->testPublication(
            $trial->template,
            $trial->version,
            $trial->student,
            $trial->assignment,
            companions: $trial->companions,
            sharing: $trial->sharing,
            includeExceptions: $trial->includeExceptions,
        )
        : $this->trials->test(
            $trial->template,
            $trial->student,
            $trial->assignment,
            $trial->definition,
            $trial->useGroupDrafts,
            companions: $trial->companions,
            sharing: $trial->sharing,
        );
        return $this->documents->fromTrial($trial->student, $review);
    }
}
