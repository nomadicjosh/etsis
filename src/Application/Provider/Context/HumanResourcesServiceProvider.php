<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** HumanResources bounded context: binds the ports declared under Domain\HumanResources. */
final class HumanResourcesServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\HumanResources\Repository\PrimaryPositionRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPrimaryPositionRepository::class,
            \Domain\HumanResources\Repository\PositionRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPositionRepository::class,
            \Domain\HumanResources\Repository\EmploymentDatesRepository::class =>
                \Infrastructure\Persistence\Repository\SqlEmploymentDatesRepository::class,
            \Domain\HumanResources\Repository\HrLibraryRepository::class =>
                \Infrastructure\Persistence\Repository\SqlHrLibraryRepository::class,
            \Domain\HumanResources\Repository\EmploymentProjectionVerifier::class =>
                \Infrastructure\Projection\SqlEmploymentProjectionVerifier::class,
            \Domain\HumanResources\Repository\TimePolicyState::class =>
                \Infrastructure\Persistence\Repository\SqlTimePolicyState::class,
            \Domain\HumanResources\Repository\TimeRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTimeRepository::class,
        ];
    }
}
