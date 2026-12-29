<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Student bounded context: binds the ports declared under Domain\Student. */
final class StudentServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Student\Repository\StandingProposalTermRepository::class =>
                \Infrastructure\Persistence\Repository\SqlStandingProposalTermRepository::class,
            \Domain\Student\Repository\StandingPolicyTargetRepository::class =>
                \Infrastructure\Persistence\Repository\SqlStandingPolicyTargetRepository::class,
            \Domain\Student\Repository\StandingProposalPolicyState::class =>
                \Infrastructure\Persistence\Repository\SqlStandingProposalPolicyState::class,
            \Domain\Student\Repository\StudentDecisionProjectionVerifier::class =>
                \Infrastructure\Projection\SqlStudentDecisionProjectionVerifier::class,
            \Domain\Student\Repository\HiatusImpactRepository::class =>
                \Infrastructure\Persistence\Repository\SqlHiatusImpactRepository::class,
            \Domain\Student\Repository\HiatusRepository::class =>
                \Infrastructure\Persistence\Repository\SqlHiatusRepository::class,
            \Domain\Student\Repository\RestrictionRepository::class =>
                \Infrastructure\Persistence\Repository\SqlRestrictionRepository::class,
            \Domain\Student\Repository\StudentActivityRepository::class =>
                \Infrastructure\Persistence\Repository\SqlStudentActivityRepository::class,
            \Domain\Student\Repository\EnrollmentLoadPolicyRepository::class =>
                \Infrastructure\Persistence\Repository\SqlEnrollmentLoadPolicyRepository::class,
            \Domain\Student\Repository\LoadDeterminationRepository::class =>
                \Infrastructure\Persistence\Repository\SqlLoadDeterminationRepository::class,
            \Domain\Student\Repository\EnrollmentLoadRepository::class =>
                \Infrastructure\Persistence\Repository\SqlEnrollmentLoadRepository::class,
            \Domain\Student\Repository\TermCensusRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTermCensusRepository::class,
            \Domain\Student\Repository\StandingCorrectionReviewRepository::class =>
                \Infrastructure\Persistence\Repository\SqlStandingCorrectionReviewRepository::class,
            \Domain\Student\Repository\StudentStandingRepository::class =>
                \Infrastructure\Persistence\Repository\SqlStudentStandingRepository::class,
            \Domain\Student\Repository\StudentProgramStatusRepository::class =>
                \Infrastructure\Persistence\Repository\SqlStudentProgramStatusRepository::class,
            \Domain\Student\Repository\StudentPrimaryProgramRepository::class =>
                \Infrastructure\Persistence\Repository\SqlStudentPrimaryProgramRepository::class,
            \Domain\Student\Repository\StudentRecordRepository::class =>
                \Infrastructure\Persistence\Repository\SqlStudentRecordRepository::class,
            \Domain\Student\Repository\StudentSpecializationRepository::class =>
                \Infrastructure\Persistence\Repository\SqlStudentSpecializationRepository::class,
            \Domain\Student\Repository\StandingUpdatesRepository::class =>
                \Infrastructure\Persistence\Repository\SqlStandingUpdatesRepository::class,
        ];
    }

    protected function wire(): void
    {
        $this->codefy->delegate(\Domain\Student\ValueObject\HiatusPolicy::class, function () {
            return new \Domain\Student\ValueObject\HiatusPolicy(
                $this->codefy->configContainer->array(
                    "student.hiatus_proposals",
                    \Domain\Student\ValueObject\HiatusPolicy::DEFAULTS,
                ),
            );
        });
    }
}
