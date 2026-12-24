<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeAuditDocuments;
use Domain\DegreeAudit\Service\DegreeProgressService;

/** Uses the same authorized, audited read as the staff specialization progress screen; records nothing else. */
final readonly class SpecializationProgressDocumentQueryHandler implements QueryHandler
{
    public function __construct(
        private DegreeProgressService $progress,
        private DegreeAuditDocuments $documents,
    ) {
    }

    public function handle(SpecializationProgressDocumentQuery|Query $query): string
    {
        /** @var SpecializationProgressDocumentQuery $query */
        return $this->documents->fromSpecialization(
            $query->student,
            $this->progress->specialization($query->student, $query->assignment, $query->specialization),
        );
    }
}
