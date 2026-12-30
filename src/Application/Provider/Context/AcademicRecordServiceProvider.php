<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** AcademicRecord bounded context: binds the ports declared under Domain\AcademicRecord. */
final class AcademicRecordServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\AcademicRecord\Repository\AcademicProjectionVerifier::class =>
                \Infrastructure\Projection\SqlAcademicProjectionVerifier::class,
            \Domain\AcademicRecord\Repository\GradeChangeRepository::class =>
                \Infrastructure\Persistence\Repository\SqlGradeChangeRepository::class,
            \Domain\AcademicRecord\Repository\ImportedCreditRepository::class =>
                \Infrastructure\Persistence\Repository\SqlImportedCreditRepository::class,
            \Domain\AcademicRecord\Repository\AcademicCreditRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAcademicCreditRepository::class,
            \Domain\AcademicRecord\Repository\WorkPursuitRepository::class =>
                \Infrastructure\Persistence\Repository\SqlWorkPursuitRepository::class,
            \Domain\AcademicRecord\Repository\AcademicDateReconciliation::class =>
                \Infrastructure\Projection\SqlAcademicDateReconciliation::class,
            \Domain\AcademicRecord\Repository\AcademicUpdatesRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAcademicUpdatesRepository::class,
        ];
    }
}
