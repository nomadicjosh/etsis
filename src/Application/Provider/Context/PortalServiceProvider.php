<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Portal bounded context: binds the ports declared under Domain\Portal. */
final class PortalServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Portal\Repository\PaymentRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPaymentRepository::class,
            \Domain\Portal\Service\PaymentGateway::class => \Infrastructure\Payments\ConfiguredPaymentGateway::class,
            \Domain\Portal\Repository\CampusRepository::class =>
                \Infrastructure\Persistence\Repository\SqlCampusRepository::class,
            \Domain\Portal\Repository\ProgramDiscoveryRepository::class =>
                \Infrastructure\Persistence\Repository\SqlProgramDiscoveryRepository::class,
            \Domain\Portal\Repository\ContentAudienceRepository::class =>
                \Infrastructure\Persistence\Repository\SqlContentAudienceRepository::class,
            \Domain\Portal\Repository\AnnouncementRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAnnouncementRepository::class,
            \Domain\Portal\Service\ContentMarkup::class => \Infrastructure\Portal\SymfonyContentMarkup::class,
            \Domain\Portal\Repository\PagePublicationRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPagePublicationRepository::class,
            \Domain\Portal\Repository\NavigationRepository::class =>
                \Infrastructure\Persistence\Repository\SqlNavigationRepository::class,
            \Domain\Portal\Repository\PortalRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPortalRepository::class,
        ];
    }

    protected function wire(): void
    {
        $this->codefy->delegate(\Application\View\CampusRenderer::class, fn () => new \Application\View\CampusRenderer(
            $this->codefy->make(\Qubus\Config\ConfigContainer::class),
            $this->codefy->make(\Codefy\Framework\Auth\Gate::class),
            $this->codefy->make(\Domain\Portal\Service\NavigationService::class),
            $this->codefy->make(\Application\Aid\PellFeature::class),
            $this->codefy->make(\Domain\Shared\Service\InstitutionIdentity::class),
        ));
    }
}
