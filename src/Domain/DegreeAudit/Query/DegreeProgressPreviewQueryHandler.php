<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeProgressService;
use Domain\DegreeAudit\ValueObject\DegreeAuditReport;
use Domain\Portal\ValueObject\StudentDegreeProgress;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class DegreeProgressPreviewQueryHandler implements QueryHandler
{
    public function __construct(private DegreeProgressService $progress)
    {
    }

    public function handle(DegreeProgressPreviewQuery|Query $query): array
    {
        /** @var DegreeProgressPreviewQuery $query */
        $review = $this->progress->preview($query->student, $query->assignment);
        if (($review['status'] ?? null) === 'review' && !isset($review['components'])) {
            // The readable audit is derived from the same evaluated result; nothing is recalculated.
            $report = DegreeAuditReport::fromProgress(new StudentDegreeProgress($review)->describe());
            if ($report !== null) {
                $review['report'] = $report;
            }
        }
        return $review;
    }
}
