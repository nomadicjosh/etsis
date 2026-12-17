<?php

declare(strict_types=1);

namespace Application\Http\Middleware;

use Codefy\Framework\Auth\Sentinel;
use Codefy\Framework\Http\Middleware\Auth\AuthenticationMiddleware;
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface};
use Qubus\Http\Session\SessionEntity;
use Qubus\Config\ConfigContainer;
use Domain\Shared\Operations\MaintenanceMode;
use Application\Http\Security\MaintenanceAccess;

/** Uses framework credential verification with a fixed, non-identifying failure notice. */
final readonly class PasswordAuthenticationMiddleware implements MiddlewareInterface
{
    public function __construct(
        private Sentinel $auth,
        private ConfigContainer $config,
        private MaintenanceMode $maintenance,
        private MaintenanceAccess $maintenanceAccess,
    ) {
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $user = $this->auth->authenticate($request);
        if (
            !($user instanceof SessionEntity)
            || ($this->maintenance->status()->paused() && !$this->maintenanceAccess->permitsLogin($user))
        ) {
            $body = $request->getParsedBody();
            $selection = \Application\Http\Security\PortalContinuation::fields(is_array($body) ? $body : []);
            return new RedirectResponse(
                "/" .
                    trim($this->config->string("auth.login_route", "login"), "/") .
                    "/" .
                    "?notice=credentials" .
                    ($selection === [] ? '' : '&' . http_build_query($selection)),
            );
        }
        return $handler->handle($request->withAttribute(AuthenticationMiddleware::AUTH_ATTRIBUTE, $user));
    }
}
