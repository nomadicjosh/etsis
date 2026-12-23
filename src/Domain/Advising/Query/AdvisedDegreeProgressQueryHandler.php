<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisorService;
use Domain\DegreeAudit\Service\DegreeProgressReader;
use Domain\DegreeAudit\ValueObject\DegreeAuditReport;
use Domain\Portal\ValueObject\StudentDegreeProgress;
use Domain\Shared\Exception\AccessDeniedException;

final readonly class AdvisedDegreeProgressQueryHandler implements QueryHandler
{
    public function __construct(private AdvisorService $advisors, private DegreeProgressReader $progress)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdvisedDegreeProgressQuery|Query $query): array
    {
        /** @var AdvisedDegreeProgressQuery $query */
        $q = $query;
        $actor = $this->advisors->requireAdvisor($q->student, $q->pursuit);
        $result = DegreeAuditReport::attach(
            new StudentDegreeProgress($this->progress->student($q->student, $q->pursuit))->describe(),
        );
        if ($actor->value !== $this->advisors->requireAdvisor($q->student, $q->pursuit)->value) {
            throw new AccessDeniedException("The advising reader changed.");
        }
        $this->advisors->recordProgressRead($q->student, $q->pursuit, $actor);
        return ['student_id' => $q->student->value, 'pursuit_id' => $q->pursuit->value] + $result;
    }
}
