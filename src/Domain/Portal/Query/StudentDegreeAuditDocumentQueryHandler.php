<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeAuditDocuments;
use Domain\Portal\Service\StudentProgressService;

/** Reuses the owner-verified progress read; the document is rendered from its report and records nothing. */
final readonly class StudentDegreeAuditDocumentQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentProgressService $progress,
        private DegreeAuditDocuments $documents,
    ) {
    }

    public function handle(StudentDegreeAuditDocumentQuery|Query $query): string
    {
        /** @var StudentDegreeAuditDocumentQuery $query */
        return $this->documents->fromView(
            $query->student,
            $this->progress->review($query->student, $query->assignment),
        );
    }
}
