<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** WebsiteForms bounded context: binds the ports declared under Domain\WebsiteForms. */
final class WebsiteFormsServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\WebsiteForms\Repository\NewsletterRepository::class =>
                \Infrastructure\Persistence\Repository\SqlNewsletterRepository::class,
            \Domain\WebsiteForms\Service\NewsletterPolicy::class =>
                \Infrastructure\WebsiteForms\ConfiguredNewsletterPolicy::class,
            \Domain\WebsiteForms\Service\NewsletterGateway::class =>
                \Infrastructure\WebsiteForms\RestNewsletterGateway::class,
            \Domain\WebsiteForms\Repository\WebsiteFormInboxRepository::class =>
                \Infrastructure\Persistence\Repository\SqlWebsiteFormInboxRepository::class,
            \Domain\WebsiteForms\Repository\WebsiteFormRoutingRepository::class =>
                \Infrastructure\Persistence\Repository\SqlWebsiteFormRoutingRepository::class,
        ];
    }
}
