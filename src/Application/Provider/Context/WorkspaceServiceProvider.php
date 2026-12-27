<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Workspace bounded context: binds the ports declared under Domain\Workspace. */
final class WorkspaceServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Workspace\Repository\OperationsRepository::class =>
                \Infrastructure\Persistence\Repository\SqlOperationsRepository::class,
            \Domain\Workspace\Repository\WorkspaceRepository::class =>
                \Infrastructure\Persistence\Repository\SqlWorkspaceRepository::class,
            \Domain\Workspace\Repository\InstitutionProfileRepository::class =>
                \Infrastructure\Persistence\Repository\SqlInstitutionProfileRepository::class,
        ];
    }
}
