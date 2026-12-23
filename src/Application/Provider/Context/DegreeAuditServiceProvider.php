<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** DegreeAudit bounded context: binds the ports declared under Domain\DegreeAudit. */
final class DegreeAuditServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\DegreeAudit\Repository\TransferInstitutionDirectory::class =>
                \Infrastructure\Persistence\Repository\SqlTransferInstitutionDirectory::class,
            \Domain\DegreeAudit\Service\DegreeProgressReader::class =>
                \Domain\DegreeAudit\Service\DegreeProgressService::class,
            \Domain\DegreeAudit\Repository\RequirementAdjustmentRepository::class =>
                \Infrastructure\Persistence\Repository\SqlRequirementAdjustmentRepository::class,
            \Domain\DegreeAudit\Repository\StudentRequirementsRepository::class =>
                \Infrastructure\Persistence\Repository\SqlStudentRequirementsRepository::class,
            \Domain\DegreeAudit\Repository\CourseGroupRepository::class =>
                \Infrastructure\Persistence\Repository\SqlCourseGroupRepository::class,
            \Domain\DegreeAudit\Repository\RequirementsRepository::class =>
                \Infrastructure\Persistence\Repository\SqlRequirementsRepository::class,
            \Domain\DegreeAudit\Repository\DegreeProgressRecordRepository::class =>
                \Infrastructure\Persistence\Repository\SqlDegreeProgressRecordRepository::class,
            \Domain\DegreeAudit\Repository\AcademicInputRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAcademicInputRepository::class,
            \Domain\DegreeAudit\Repository\AcademicWorkRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAcademicWorkRepository::class,
            \Domain\DegreeAudit\Service\DegreeAuditDocumentRenderer::class =>
                \Infrastructure\Documents\DegreeAuditPdfRenderer::class,
        ];
    }
}
