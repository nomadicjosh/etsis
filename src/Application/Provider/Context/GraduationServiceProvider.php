<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Graduation bounded context: binds the ports declared under Domain\Graduation. */
final class GraduationServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Graduation\Repository\GraduationRepository::class =>
                \Infrastructure\Persistence\Repository\SqlGraduationRepository::class,
            \Domain\Graduation\Repository\GraduationReportReconciliation::class =>
                \Infrastructure\Projection\SqlGraduationReportReconciliation::class,
            \Domain\Graduation\Repository\GraduationUpdatesRepository::class =>
                \Infrastructure\Persistence\Repository\SqlGraduationUpdatesRepository::class,
        ];
    }
}
