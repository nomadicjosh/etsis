<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Catalog bounded context: binds the ports declared under Domain\Catalog. */
final class CatalogServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Catalog\Repository\SpecializationPolicyRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSpecializationPolicyRepository::class,
            \Domain\Catalog\Repository\ProgramSpecializationRepository::class =>
                \Infrastructure\Persistence\Repository\SqlProgramSpecializationRepository::class,
            \Domain\Catalog\Repository\CatalogProjectionVerifier::class =>
                \Infrastructure\Projection\SqlCatalogProjectionVerifier::class,
            \Domain\Catalog\Repository\ProgramDefinitionRepository::class =>
                \Infrastructure\Persistence\Repository\SqlProgramDefinitionRepository::class,
            \Domain\Catalog\Repository\ClassificationRepository::class =>
                \Infrastructure\Persistence\Repository\SqlClassificationRepository::class,
            \Domain\Catalog\Repository\SubjectRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSubjectRepository::class,
            \Domain\Catalog\Repository\CourseSearchRepository::class =>
                \Infrastructure\Persistence\Repository\SqlCourseSearchRepository::class,
            \Domain\Catalog\Repository\CourseTextProjection::class =>
                \Infrastructure\Persistence\Repository\SqlCourseTextProjection::class,
            \Domain\Catalog\Repository\OfferingTemplateRepository::class =>
                \Infrastructure\Persistence\Repository\SqlOfferingTemplateRepository::class,
            \Domain\Catalog\Repository\TermReportingDefaultRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTermReportingDefaultRepository::class,
            \Domain\Catalog\Repository\ReportingHierarchyRepository::class =>
                \Infrastructure\Persistence\Repository\SqlReportingHierarchyRepository::class,
            \Domain\Catalog\Service\CatalogEnrollment::class => \Domain\Catalog\Service\InitialCatalogEnrollment::class,
            \Domain\Catalog\Repository\CatalogYearRepository::class =>
                \Infrastructure\Persistence\Repository\SqlCatalogYearRepository::class,
            \Domain\Catalog\Repository\SectionInstructorRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSectionInstructorRepository::class,
            \Domain\Catalog\Repository\CatalogWorkflowRepository::class =>
                \Infrastructure\Persistence\Repository\SqlCatalogWorkflowRepository::class,
            \Domain\Catalog\Repository\CatalogRevisionRepository::class =>
                \Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository::class,
            \Domain\Catalog\Repository\CatalogRepository::class =>
                \Infrastructure\Persistence\Repository\DbalCatalogRepository::class,
        ];
    }
}
