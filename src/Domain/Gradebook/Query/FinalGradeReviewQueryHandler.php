<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class FinalGradeReviewQueryHandler implements QueryHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    /** @return array<string, mixed> */
    public function handle(FinalGradeReviewQuery|Query $query): array
    {
        /** @var FinalGradeReviewQuery $query */
        $q = $query;
        return $this->gradebook->reviewFinalGrade(
            $q->student,
            $q->section,
            $q->grade,
            $q->version,
            $q->assignment,
            $q->reason,
            $q->effectiveOn,
            $q->gradeEvidence,
            $q->courseworkRevision,
            $q->enrollment,
            $q->initialOnly,
            $q->reconcileQuantities,
            $q->attemptedMilli,
        );
    }
}
