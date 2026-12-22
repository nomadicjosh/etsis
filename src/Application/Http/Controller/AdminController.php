<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Codefy\CommandBus\CommandBus;
use Codefy\Framework\Http\BaseController;
use Domain\User\Command\DestroyAdminUserCommand;
use Domain\User\Command\EditAdminUserCommand;
use Domain\User\Command\StoreAdminUserCommand;
use Domain\User\Validator\DestroyUserValidator;
use Domain\User\Validator\StoreUserValidator;
use Domain\User\Validator\UpdateUserValidator;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;
use Qubus\Routing\Exceptions\NamedRouteNotFoundException;
use Qubus\Routing\Exceptions\RouteParamFailedConstraintException;
use Qubus\Routing\Psr7Router;

use function array_values;
use function Codefy\Framework\Helpers\trans;
use function Codefy\Framework\Helpers\view;
use function json_encode;

final class AdminController extends BaseController
{
    private string $dashboardTemplate = 'framework::backend/index';

    public function __construct(protected Psr7Router $router, private readonly CommandBus $commands)
    {
    }

    /**
     * @throws RouteParamFailedConstraintException
     * @throws NamedRouteNotFoundException
     * @throws \Exception
     */
    public function index(): ResponseInterface
    {
        return view(
            template: $this->dashboardTemplate,
            data: [
                'title' => 'Dashboard'
            ]
        );
    }

    /**
     * @throws \Exception
     */
    public function users(): ResponseInterface
    {
        return $this->redirect(url: '/admin/workspace/people/');
    }

    /**
     * @throws RouteParamFailedConstraintException
     * @throws NamedRouteNotFoundException
     * @throws \Exception
     * @throws \ReflectionException
     */
    public function store(ServerRequest $request): ResponseInterface
    {
        $this->commands->execute(new StoreAdminUserCommand(
            StoreUserValidator::make($request)
        ));

        return $this->redirect(
            url: $this->router->url(
                name: 'admin.users'
            )
        );
    }

    /**
     * @throws RouteParamFailedConstraintException
     * @throws NamedRouteNotFoundException
     * @throws \ReflectionException
     * @throws \Exception
     */
    public function edit(ServerRequest $request): ResponseInterface
    {
        $this->commands->execute(new EditAdminUserCommand(
            UpdateUserValidator::make($request)
        ));

        return $this->redirect(
            url: $this->router->url(
                name: 'admin.users'
            )
        );
    }

    /**
     * @throws RouteParamFailedConstraintException
     * @throws \ReflectionException
     * @throws NamedRouteNotFoundException
     */
    public function destroy(ServerRequest $request): ResponseInterface
    {
        $this->commands->execute(new DestroyAdminUserCommand(
            DestroyUserValidator::make($request)
        ));

        return $this->redirect(
            url: $this->router->url(
                name: 'admin.users'
            )
        );
    }
}
