<?php

declare(strict_types=1);

namespace Application\Http\Middleware;

use Codefy\Framework\Auth\Gate;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\AuthenticationRequiredException;
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface};
use Qubus\Config\ConfigContainer;

/** Runs after request binding; domain-specific action permissions still apply afterward. */
final readonly class WorkspaceAccessMiddleware implements MiddlewareInterface
{
    public function __construct(private Gate $gate, private ConfigContainer $config)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = rawurldecode($request->getUri()->getPath());
        if (preg_match('~(?:^|/)(?:admin(?:/|$)|sis/ui(?:/|$))~i', $path) !== 1) {
            return $handler->handle($request);
        }
        $page = in_array($request->getMethod(), ['GET', 'HEAD'], true)
        && preg_match('~(?:^|/)admin(?:/|$)~i', $path) === 1;
        if (!$this->gate->isLoggedIn()) {
            if ($page) {
                return new RedirectResponse('/' . trim($this->config->string('auth.login_route', 'login'), '/') . '/');
            }
            throw new AuthenticationRequiredException('Authentication required.');
        }
        if (!$this->gate->can('admin:dashboard')) {
            if ($page) {
                return new RedirectResponse('/portal/student/');
            }
            throw new AccessDeniedException('Access denied.');
        }
        return $handler->handle($request);
    }
}
