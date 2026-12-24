<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Registration bounded context: binds the ports declared under Domain\Registration. */
final class RegistrationServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Registration\Repository\GraduateApprovalState::class =>
                \Infrastructure\Persistence\Repository\SqlGraduateApprovalState::class,
            \Domain\Registration\Repository\GraduateRegistrationPolicyState::class =>
                \Infrastructure\Persistence\Repository\SqlGraduateRegistrationPolicyState::class,
            \Domain\Registration\Repository\SectionProgramPolicyRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSectionProgramPolicyRepository::class,
            \Domain\Registration\Waitlist\WaitlistProjectionVerifier::class =>
                \Infrastructure\Projection\SqlWaitlistProjectionVerifier::class,
            \Domain\Registration\Repository\GraduateHistoryVerifier::class =>
                \Infrastructure\Projection\SqlGraduateHistoryVerifier::class,
            \Domain\Registration\Repository\MeetingPlanVerifier::class =>
                \Infrastructure\Projection\SqlMeetingPlanVerifier::class,
            \Domain\Registration\Repository\SectionVersionRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSectionVersionRepository::class,
            \Domain\Registration\Repository\EnrollmentHistoryRepository::class =>
                \Infrastructure\Persistence\Repository\SqlEnrollmentHistoryRepository::class,
            \Domain\Registration\Repository\SectionCourseBindingRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSectionCourseBindingRepository::class,
            \Domain\Registration\Repository\CourseDropRepository::class =>
                \Infrastructure\Persistence\Repository\SqlCourseDropRepository::class,
            \Domain\Registration\Repository\SectionClassificationRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSectionClassificationRepository::class,
            \Domain\Registration\Repository\DropPolicyRepository::class =>
                \Infrastructure\Persistence\Repository\SqlDropPolicyRepository::class,
            \Domain\Registration\Repository\SectionChangeSearch::class =>
                \Infrastructure\Persistence\Repository\SqlSectionChangeSearch::class,
            \Domain\Registration\Repository\RegistrationBatchRepository::class =>
                \Infrastructure\Persistence\Repository\SqlRegistrationBatchRepository::class,
            \Domain\Registration\Repository\PrerequisitePermissionRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPrerequisitePermissionRepository::class,
            \Domain\Registration\Repository\FacultyScheduleRepository::class =>
                \Infrastructure\Persistence\Repository\SqlFacultyScheduleRepository::class,
            \Domain\Registration\Repository\RegistrationScheduleRepository::class =>
                \Infrastructure\Persistence\Repository\SqlRegistrationScheduleRepository::class,
            \Domain\Registration\Repository\SectionMeetingPlanRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSectionMeetingPlanRepository::class,
            \Domain\Registration\Repository\RegistrationUpdatesRepository::class =>
                \Infrastructure\Persistence\Repository\SqlRegistrationUpdatesRepository::class,
            \Domain\Registration\Repository\EnrollmentUpdatesRepository::class =>
                \Infrastructure\Persistence\Repository\SqlEnrollmentUpdatesRepository::class,
            \Domain\Registration\Repository\RegistrationOpenRepository::class =>
                \Infrastructure\Persistence\Repository\SqlRegistrationOpenRepository::class,
            \Domain\Registration\Repository\CoRequisiteRepository::class =>
                \Infrastructure\Persistence\Repository\SqlCoRequisiteRepository::class,
            \Domain\Registration\Repository\SectionEnrollmentReviewRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSectionEnrollmentReviewRepository::class,
            \Domain\Registration\Repository\RegistrationWindowRepository::class =>
                \Infrastructure\Persistence\Repository\SqlRegistrationWindowRepository::class,
            \Domain\Registration\Repository\SectionContactTimeRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSectionContactTimeRepository::class,
            \Domain\Registration\Repository\ContactHoursPolicyReader::class =>
                \Infrastructure\HumanResources\WorkloadContactPolicyReader::class,
            \Domain\Registration\Waitlist\WaitlistRepository::class =>
                \Infrastructure\Persistence\Waitlist\SqlWaitlistRepository::class,
            \Domain\Registration\Waitlist\WaitlistPriorityFacts::class =>
                \Domain\DegreeAudit\Service\WaitlistPriorityFactsReader::class,
            \Domain\Registration\Repository\RegistrationRepository::class =>
                \Infrastructure\Persistence\Repository\SqlRegistrationRepository::class,
            \Domain\Registration\Service\RegistrationBilling::class =>
                \Infrastructure\Persistence\EventSourcedRegistrationBilling::class,
        ];
    }
}
