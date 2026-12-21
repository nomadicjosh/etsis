<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\View\CampusRenderer;
use Application\Http\Security\LoginCookieReader;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\User\Command\SignOutCommand;
use Domain\User\Query\MaintenancePausedQuery;
use Domain\User\Query\PublicRegistrationPolicyQuery;
use Codefy\Framework\Auth\Gate;
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;
use Qubus\Routing\Exceptions\NamedRouteNotFoundException;
use Qubus\Routing\Exceptions\RouteParamFailedConstraintException;
use Qubus\Routing\Psr7Router;
use Application\Http\Security\PortalContinuation;

final readonly class AuthController
{
    public function __construct(
        private Psr7Router $router,
        private CampusRenderer $renderer,
        private Gate $gate,
        private LoginCookieReader $cookies,
        private CommandBus $commands,
        private QueryBus $queries,
        private \Application\Http\Security\InstitutionalSignInOptions $institutionalOptions,
        private \Application\Http\Security\InstitutionalBrowserCookies $institutionalCookies,
    ) {
    }

    public function auth(ServerRequest $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $query = PortalContinuation::query(is_array($body) ? $body : []);
        // The session cookie is written after this response. Resolve access on the next GET.
        return new RedirectResponse($this->queries->execute(new MaintenancePausedQuery())
            ? '/admin/' : "/portal/sign-in/" . $query);
    }

    /**
     * @throws RouteParamFailedConstraintException
     * @throws NamedRouteNotFoundException
     */
    public function login(ServerRequest $request): ResponseInterface
    {
        $fields = PortalContinuation::fields($request->getQueryParams());
        $query = PortalContinuation::query($request->getQueryParams());
        $maintenance = $this->queries->execute(new MaintenancePausedQuery());
        $notice = $request->getQueryParams()['notice'] ?? null;
        $institutionalNotice = in_array($notice, ['institutional', 'institutional-cancelled'], true) ? $notice : null;
        if (
            !$maintenance && $this->gate->isLoggedIn() && $institutionalNotice === null
            && ($request->getQueryParams()['switch'] ?? null) !== '1'
        ) {
            return new RedirectResponse("/portal/sign-in/" . $query);
        }
        $failed = ($request->getQueryParams()["notice"] ?? null) === "credentials";
        try {
            $publicRegistrationEnabled = $this->queries->execute(new PublicRegistrationPolicyQuery())->enabled;
        } catch (\Throwable) {
            // Unavailable signup settings never prevent an existing account from signing in.
            $publicRegistrationEnabled = false;
        }
        return $this->renderer->render("auth", $failed ? "Check your sign-in details" : "Welcome back", [
            "signInFailed" => $failed,
            'institutionalNotice' => $institutionalNotice,
            'institutionalProviders' => $this->institutionalOptions->providers($request),
            'institutionalPending' => $this->institutionalCookies->read($request) !== null,
            "mode" => "login",
            "url" => $this->router->url("auth"),
            'continuation' => $fields,
            'applicationSelection' => ($fields['continue'] ?? null) === 'apply'
                ? PortalContinuation::selection($fields) : [],
            "maintenanceActive" => $maintenance,
            'publicRegistrationEnabled' => $publicRegistrationEnabled,
        ]);
    }

    /**
     * @throws RouteParamFailedConstraintException
     * @throws NamedRouteNotFoundException
     */
    public function confirmLogout(): ResponseInterface
    {
        return $this->renderer->render("auth", "Sign out", [
            "mode" => "logout",
            "url" => $this->router->url("auth.logout"),
            'continuation' => [],
        ]);
    }

    /**
     * @throws RouteParamFailedConstraintException
     * @throws NamedRouteNotFoundException
     */
    public function logout(ServerRequest $request): ResponseInterface
    {
        $this->commands->execute(new SignOutCommand(
            $this->institutionalCookies->read($request)?->secret,
            $this->cookies->read($request),
        ));
        return $this->institutionalCookies->clear(new RedirectResponse($this->router->url("auth.login")));
    }
}
