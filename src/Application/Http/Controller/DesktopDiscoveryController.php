<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Codefy\QueryBus\QueryBus;
use Domain\Shared\Query\InstitutionNameQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Qubus\Config\ConfigContainer;
use Qubus\Exception\Data\TypeException;

/** Public compatibility and branding metadata that etSIS Desktop reads before it opens sign-in. */
final readonly class DesktopDiscoveryController
{
    /** Desktop clients refuse a longer name, while etSIS itself accepts up to 120 characters. */
    private const int NAME_LIMIT = 100;

    public function __construct(private ConfigContainer $config, private QueryBus $queries)
    {
    }

    /**
     * @throws TypeException
     */
    public function discover(): JsonResponse
    {
        return new JsonResponse([
            'application' => 'etsis',
            'protocol' => 1,
            'minimum_client_version' => '0.1.0',
            'login_path' => '/' . trim((string) $this->config->getConfigKey('auth.login_route', 'login'), '/') . '/',
            'name' => $this->name(),
            'accent' => $this->config->getConfigKey('desktop.accent_color', '#426b97'),
            'logo_path' => $this->config->getConfigKey('desktop.logo_path'),
            'sso_origins' => $this->config->getConfigKey('desktop.sso_origins', []),
        ], 200, [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @throws TypeException
     */
    private function name(): string
    {
        $name = trim((string) $this->config->getConfigKey('desktop.institution_name'));
        if ($name === '') {
            $name = $this->queries->execute(new InstitutionNameQuery()) ?? 'etSIS';
        }
        return mb_strlen($name) > self::NAME_LIMIT
        ? rtrim(mb_substr($name, 0, self::NAME_LIMIT - 1)) . '…'
        : $name;
    }
}
