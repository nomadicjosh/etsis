<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeAuditDocuments;
use Domain\DegreeAudit\Service\DegreeProgressService;

/** Uses the same authorized, audited preview read as the staff progress screen. */
final readonly class DegreeAuditDocumentQueryHandler implements QueryHandler
{
    public function __construct(
        private DegreeProgressService $progress,
        private DegreeAuditDocuments $documents,
    ) {
    }

    public function handle(DegreeAuditDocumentQuery|Query $query): string
    {
        /** @var DegreeAuditDocumentQuery $query */
        return $this->documents->fromReview(
            $query->student,
            $this->progress->preview($query->student, $query->assignment),
        );
    }
}
