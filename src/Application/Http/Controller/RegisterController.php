<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Codefy\Framework\Http\BaseController;
use Application\View\CampusRenderer;
use Codefy\Framework\Auth\Gate;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\User\Command\RegisterPublicAccountCommand;
use Domain\User\Exception\AccountCreationUnavailableException;
use Domain\User\Query\PublicRegistrationPolicyQuery;
use Domain\User\Validator\RegisterUserValidator;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;
use Qubus\Routing\Exceptions\NamedRouteNotFoundException;
use Qubus\Routing\Exceptions\RouteParamFailedConstraintException;
use Qubus\Routing\Psr7Router;
use Application\Http\Security\PortalContinuation;

final class RegisterController extends BaseController
{
    public function __construct(
        protected Psr7Router $router,
        private CampusRenderer $renderer,
        private Gate $gate,
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    /**
     * @throws RouteParamFailedConstraintException
     * @throws NamedRouteNotFoundException
     * @throws \Exception
     */
    public function show(ServerRequest $request): ResponseInterface
    {
        $selection = PortalContinuation::selection($request->getQueryParams());
        if ($this->gate->isLoggedIn()) {
            if ($selection !== []) {
                return $this->redirect(url: PortalContinuation::target($selection));
            }
            return $this->redirect(
                url: $this->router->url(
                    name: 'portal.student'
                )
            );
        }

        try {
            $policy = $this->queries->execute(new PublicRegistrationPolicyQuery());
        } catch (\Throwable) {
            return $this->refuse($request, 'unavailable');
        }
        if (!$policy->enabled) {
            return $this->refuse($request, 'closed');
        }
        return $this->renderer->render(
            'auth',
            'Apply',
            [
                'mode' => 'register', 'continuation' => ['continue' => 'apply'] + $selection,
                'applicationSelection' => $selection,
                'registrationEmailDomains' => $policy->emailDomains,
                'url' => $this->router->url(name: 'register.create'),
            ]
        );
    }

    /**
     * @throws RouteParamFailedConstraintException
     * @throws NamedRouteNotFoundException
     * @throws \Exception
     * @throws \ReflectionException
     */
    public function create(ServerRequest $request): ResponseInterface
    {
        $selection = PortalContinuation::selection((array) $request->getParsedBody());
        if ($this->gate->isLoggedIn()) {
            return $this->redirect(url: $selection === [] ? '/portal/student/'
                : PortalContinuation::target($selection));
        }
        try {
            $policy = $this->queries->execute(new PublicRegistrationPolicyQuery());
        } catch (\Throwable) {
            return $this->refuse($request, 'unavailable');
        }
        if (!$policy->enabled) {
            return $this->refuse($request, 'closed');
        }
        $body = $request->getParsedBody();
        $email = is_array($body) ? ($body['email'] ?? null) : null;
        if (!$policy->permits(is_string($email) ? trim($email) : null)) {
            return $this->refuse($request, 'domain');
        }
        try {
            $this->commands->execute(new RegisterPublicAccountCommand(RegisterUserValidator::make($request)));
        } catch (\Domain\User\Exception\PublicRegistrationRefusedException $error) {
            return $this->refuse($request, $error->reason);
        } catch (\Domain\Shared\Exception\ValidationException | \Qubus\Validation\ValidationException) {
            return $this->refuse($request, 'values');
        } catch (AccountCreationUnavailableException) {
            return $this->refuse($request, 'unavailable');
        }

        return $this->redirect(
            url: $this->router->url(
                name: 'auth.login'
            ) . PortalContinuation::query(['continue' => 'apply'] + $selection)
        );
    }

    private function refuse(ServerRequest $request, string $reason): ResponseInterface
    {
        return \Application\Http\Response\RegistrationPolicyResponse::make(
            $request,
            $reason,
            $this->router->url(name: 'auth.login'),
        );
    }
}
