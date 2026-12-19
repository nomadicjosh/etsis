<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Codefy\Framework\Http\BaseController;
use Application\View\CampusRenderer;
use Qubus\Config\ConfigContainer;
use Codefy\CommandBus\CommandBus;
use Codefy\CommandBus\Exceptions\CommandCouldNotBeHandledException;
use Codefy\CommandBus\Exceptions\CommandPropertyNotFoundException;
use Codefy\CommandBus\Exceptions\UnresolvableCommandHandlerException;
use Codefy\Framework\Factory\FileLoggerFactory;
use Codefy\Framework\Proxy\Codefy;
use Codefy\QueryBus\QueryBus;
use Domain\Person\Query\SignedInPersonQuery;
use Domain\User\Command\UpdateUserCommand;
use Domain\User\Command\UpdateUserPasswordCommand;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\User\Validator\UpdateUserPasswordValidator;
use Domain\User\Validator\UpdateProfileValidator;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;
use Qubus\Routing\Exceptions\NamedRouteNotFoundException;
use Qubus\Routing\Exceptions\RouteParamFailedConstraintException;
use Qubus\Routing\Psr7Router;

use function Codefy\Framework\Helpers\trans;
use function Codefy\Framework\Helpers\user;
use function Codefy\Framework\Helpers\view;

final class ProfileController extends BaseController
{
    private string $profileTemplate = 'framework::backend/profile';

    public function __construct(
        protected Psr7Router $router,
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    /**
     * @throws RouteParamFailedConstraintException
     * @throws NamedRouteNotFoundException
     * @throws \ReflectionException
     * @throws \Exception
     */
    public function index(
        CampusRenderer $renderer,
        ConfigContainer $config,
    ): ResponseInterface {
        $current = user();
        if (!is_object($current)) {
            throw new AccessDeniedException('Sign in to manage your profile.');
        }
        $profile = [];
        foreach (['username', 'first_name', 'middle_name', 'last_name', 'email'] as $field) {
            $profile[$field] = is_string($current->{$field} ?? null) ? $current->{$field} : '';
        }

        return view(
            template: $this->profileTemplate,
            data: [
                'title' => trans('User Profile'),
                'profile' => $profile,
                'photoOwner' => $this->queries->execute(new SignedInPersonQuery()),
                'passwordLength' => $config->integer('auth.password_min_length', 26),
                'backUrl' => $renderer->canUseWorkspace() ? '/admin/' : '/portal/student/',
                'url' => $this->router->url(name: 'admin.profile.update'),
            ]
        )->withHeader('Cache-Control', 'private, no-store, max-age=0')
            ->withHeader('Content-Security-Policy', "default-src 'self'; script-src 'self'; "
                . "style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src 'self' blob:; "
                . "font-src 'self'; "
                . "connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
    }

    /**
     * @throws RouteParamFailedConstraintException
     * @throws NamedRouteNotFoundException
     * @throws \Exception
     * @throws \ReflectionException
     */
    public function update(ServerRequest $request): ResponseInterface
    {
        if (!empty($request->get('password'))) {
            $this->dispatch(
                new UpdateUserPasswordCommand(data: UpdateUserPasswordValidator::make($request)->toDtoArray()),
                trans('Password was updated successfully.'),
                trans('Password could not be updated. Please try again later.'),
                'Password update failed.',
            );
            return $this->redirect(
                url: $this->router->url(
                    name: 'auth.login'
                )
            );
        }
        $this->dispatch(
            new UpdateUserCommand(data: UpdateProfileValidator::make($request)->toDtoArray()),
            trans('Profile was updated successfully.'),
            trans('Could not update the profile.'),
            'User update failed.',
        );
        return $this->redirect(
            url: $this->router->url(
                name: 'admin.profile'
            )
        );
    }

    /** Records the account change and reports the outcome as a flash message, as the account screens do. */
    private function dispatch(
        UpdateUserCommand|UpdateUserPasswordCommand $command,
        string $success,
        string $failure,
        string $logged,
    ): void {
        try {
            $this->commands->execute($command);
            Codefy::$PHP->flash->success(message: $success);
        } catch (
            \PDOException |
            CommandPropertyNotFoundException |
            \ReflectionException |
            UnresolvableCommandHandlerException |
            CommandCouldNotBeHandledException
        ) {
            Codefy::$PHP->flash->error(message: $failure);
            FileLoggerFactory::getLogger()->error(message: $logged, context: ['ProfileController' => 'update()']);
        }
    }
}
