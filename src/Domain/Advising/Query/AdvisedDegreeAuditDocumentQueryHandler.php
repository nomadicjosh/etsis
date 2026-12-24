<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisorService;
use Domain\DegreeAudit\Service\DegreeAuditDocuments;
use Domain\DegreeAudit\Service\DegreeProgressReader;
use Domain\DegreeAudit\ValueObject\DegreeAuditReport;
use Domain\Portal\ValueObject\StudentDegreeProgress;
use Domain\Shared\Exception\AccessDeniedException;

/** Same advisor checks and audited read as the advising progress screen. */
final readonly class AdvisedDegreeAuditDocumentQueryHandler implements QueryHandler
{
    public function __construct(
        private AdvisorService $advisors,
        private DegreeProgressReader $progress,
        private DegreeAuditDocuments $documents,
    ) {
    }

    public function handle(AdvisedDegreeAuditDocumentQuery|Query $query): string
    {
        /** @var AdvisedDegreeAuditDocumentQuery $query */
        $actor = $this->advisors->requireAdvisor($query->student, $query->pursuit);
        $view = DegreeAuditReport::attach(
            new StudentDegreeProgress($this->progress->student($query->student, $query->pursuit))->describe(),
        );
        if ($actor->value !== $this->advisors->requireAdvisor($query->student, $query->pursuit)->value) {
            throw new AccessDeniedException("The advising reader changed.");
        }
        $this->advisors->recordProgressRead($query->student, $query->pursuit, $actor);
        return $this->documents->fromView($query->student, $view);
    }
}
