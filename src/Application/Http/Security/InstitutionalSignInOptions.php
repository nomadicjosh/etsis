<?php

declare(strict_types=1);

namespace Application\Http\Security;

use Domain\User\Repository\InstitutionalSsoSettingsRepository;
use Domain\User\Service\InstitutionalSsoSettingsData;
use Psr\Http\Message\ServerRequestInterface;

/** Public availability only; no credentials, tenant, domain list or account existence disclosure. */
final readonly class InstitutionalSignInOptions
{
    public function __construct(
        private InstitutionalBrowserCookies $cookies,
        private InstitutionalSsoSettingsRepository $settings,
        private InstitutionalSsoSettingsData $data,
    ) {
    }

    public function providers(ServerRequestInterface $request): array
    {
        try {
            $this->cookies->assertReady($request);
        } catch (\Throwable) {
            return [];
        }
        $available = [];
        foreach (['google', 'microsoft'] as $provider) {
            try {
                $c = $this->data->configuration($this->settings->settings($provider));
                if ($c['enabled'] && $c['connection'] !== null) {
                    $available[] = $provider;
                }
            } catch (\Throwable) {
                // One unavailable provider must not prevent password sign-in or the other provider.
                continue;
            }
        }
        return $available;
    }
}
