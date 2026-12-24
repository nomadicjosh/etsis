<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeAuditDocuments;
use Domain\DegreeAudit\Service\DegreeProgressService;

/** Uses the same authorized, audited read as the staff combined progress screen; records nothing else. */
final readonly class CombinedDegreeProgressDocumentQueryHandler implements QueryHandler
{
    public function __construct(
        private DegreeProgressService $progress,
        private DegreeAuditDocuments $documents,
    ) {
    }

    public function handle(CombinedDegreeProgressDocumentQuery|Query $query): string
    {
        /** @var CombinedDegreeProgressDocumentQuery $query */
        return $this->documents->fromCombined(
            $query->student,
            $this->progress->combined($query->student, $query->assignment),
        );
    }
}
