<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Gradebook bounded context: binds the ports declared under Domain\Gradebook. */
final class GradebookServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Gradebook\Repository\GradebookCheckpoint::class =>
                \Infrastructure\Operations\LocalGradebookCheckpoint::class,
            \Domain\Gradebook\Repository\AcademicGradeRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAcademicGradeRepository::class,
            \Domain\Gradebook\Repository\GradingScaleRepository::class =>
                \Infrastructure\Persistence\Repository\SqlGradingScaleRepository::class,
            \Domain\Gradebook\Repository\GradeComparisonPolicyState::class =>
                \Infrastructure\Persistence\Repository\SqlGradeComparisonPolicyState::class,
            \Domain\Gradebook\Repository\GradeCertificationViews::class =>
                \Infrastructure\Persistence\Repository\SqlGradeCertificationViews::class,
            \Domain\Gradebook\Repository\GradeCertificationRoster::class =>
                \Infrastructure\Persistence\Repository\SqlGradeCertificationRoster::class,
            \Domain\Gradebook\Repository\GradebookRepository::class =>
                \Infrastructure\Persistence\Repository\SqlGradebookRepository::class,
        ];
    }

    protected function wire(): void
    {
        $this->codefy->delegate(\Infrastructure\Operations\LocalGradebookCheckpoint::class, function () {
            return new \Infrastructure\Operations\LocalGradebookCheckpoint(
                $this->codefy->configContainer,
                $this->codefy->publicPath(),
                fn() => $this->codefy->make(\Infrastructure\Persistence\SqlRecords::class),
            );
        });
    }
}
