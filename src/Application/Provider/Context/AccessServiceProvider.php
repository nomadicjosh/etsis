<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Access bounded context: binds the ports declared under Domain\Access. */
final class AccessServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [];
    }

    protected function wire(): void
    {
        $this->codefy->delegate(\Domain\Access\Service\CreateFirstAdministrator::class, function () {
            return new \Domain\Access\Service\CreateFirstAdministrator(
                $this->codefy->make(\Domain\Access\Repository\AccessRepository::class),
                $this->codefy->make(\Domain\Person\Service\PersonRegistrationService::class),
                $this->codefy->make(\Domain\Access\Service\BootstrapAccess::class),
                $this->codefy->make(\Domain\Shared\Persistence\UnitOfWork::class),
                $this->codefy->configContainer->integer('auth.password_min_length', 26),
            );
        });
    }
}
