<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Service;

use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;

/** Match a requested page under one student lock, without allocating or retaining an audit result. */
final readonly class AcademicWorkMatchService
{
    public function __construct(
        private AcademicWorkService $work,
        private RequirementAdjustmentService $adjustments,
        private CourseMatchEvaluator $evaluator,
        private StudentRequirementsService $requirements,
        private UnitOfWork $transactions,
        private GradingRepublicationVerifier $grading,
    ) {
    }

    /** @return array<string,mixed> */
    public function page(
        EntityId $student,
        EntityId $assignment,
        ?EntityId $after = null,
        ?HistoryReadBudget $budget = null,
    ): array {
        $reader = $this->requirements->authorizeRead($student, $assignment);
        return $this->transactions->run(function () use ($student, $assignment, $after, $reader, $budget): array {
            // The nested page read locks the student; joined units of work hold that lock through this result.
            $budget ??= new HistoryReadBudget();
            $page = $this->work->page($student, $assignment, $after, $budget);
            $preview = $this->adjustments->allocationContext($student, $assignment, $budget);
            $requirements = $preview["requirements"];
            $context = null;
            if ($requirements !== null) {
                $requirements = $this->grading->prepare(
                    $page['items'],
                    $requirements,
                    $budget,
                    groupMinimums: $preview['effective_minimums']['groups'],
                    gpaChecks: false,
                );
                $page["items"] = $this->evaluator->page(
                    $page["items"],
                    $requirements,
                    $preview["effective_minimums"],
                );
                $context = [
                    "requirements_version_id" => $requirements["version_id"],
                    "version" => $requirements["version"],
                    "name" => $requirements["definition"]["name"],
                    "academic_year_code" => $requirements["context"]["academic_year_code"],
                    "group_reuse" => $requirements["definition"]["policies"]["group_reuse"] ?? null,
                    "cohort_changed" => $preview["cohort_changed"],
                    "approval_conflicts" =>
                        ($preview["effective_minimums"]["substitution_conflicts"] ?? []) !== [],
                ];
            }
            if ($this->requirements->authorizeRead($student, $assignment)->value !== $reader->value) {
                throw new AccessDeniedException('The requirement-match reader changed.');
            }
            return $page + [
                "matches_context" => $context,
                "match_limit" => CourseMatchEvaluator::MATCH_LIMIT,
            ];
        });
    }
}
