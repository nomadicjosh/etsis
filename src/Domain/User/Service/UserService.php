<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Codefy\CommandBus\Exceptions\CommandCouldNotBeHandledException;
use Codefy\CommandBus\Exceptions\CommandPropertyNotFoundException;
use Codefy\CommandBus\Exceptions\UnresolvableCommandHandlerException;
use Codefy\Framework\Factory\FileLoggerFactory;
use Codefy\Framework\Proxy\Codefy;
use Codefy\QueryBus\UnresolvableQueryHandlerException;
use Domain\User\Command\CreateUserCommand;
use Domain\User\Command\DeleteUserCommand;
use Domain\User\Command\UpdateUserCommand;
use Domain\User\Command\UpdateUserPasswordCommand;
use Domain\User\Query\FindUsersQuery;
use Domain\User\Validator\DestroyUserValidator;
use Domain\User\Validator\StoreUserValidator;
use Domain\User\Validator\RegisterUserValidator;
use Domain\User\Validator\UpdateUserPasswordValidator;
use Domain\User\Validator\UpdateUserValidator;
use PDOException;
use Qubus\Exception\Data\TypeException;
use ReflectionException;

use function Codefy\Framework\Helpers\trans;

final readonly class UserService
{
    public function __construct(
        private PublicAccountRegistration $publicRegistration,
        private \Codefy\CommandBus\CommandBus $commands,
        private \Codefy\QueryBus\QueryBus $queries,
    ) {
    }
    /**
     * @return array<array{
     *      'user_id':string,
     *      'username':string,
     *      'first_name':string,
     *      'middle_name':string,
     *      'last_name':string,
     *      'email':string,
     *      'role':string
     *  }> | array<mixed>
     * @throws UnresolvableQueryHandlerException
     * @throws TypeException
     * @throws ReflectionException
     */
    public function findAll(): array
    {
        $results = $this->queries->execute(new FindUsersQuery());
        if (is_array($results)) {
            return $results;
        }
        return [];
    }

    /**
     * @throws \ReflectionException
     * @throws \Exception
     */
    public function createUser(StoreUserValidator $data): void
    {
        try {
            $this->commands->execute(
                command: new CreateUserCommand(
                    data: $data->toDtoArray()
                )
            );

            Codefy::$PHP->flash->success(
                message: trans('User added successfully.'),
            );
        } catch (
            PDOException |
            CommandPropertyNotFoundException |
            \ReflectionException |
            UnresolvableCommandHandlerException |
            CommandCouldNotBeHandledException $e
        ) {
            Codefy::$PHP->flash->error(
                message: trans('Could not create user. Please try again later.'),
            );
            FileLoggerFactory::getLogger()->error(
                message: 'User creation failed.',
                context: ['AdminController' => 'create'],
            );
        }
    }

    /**
     * @throws \ReflectionException
     * @throws \Exception
     */
    public function updateUser(UpdateUserValidator $data): void
    {
        try {
            $this->commands->execute(
                command: new UpdateUserCommand(
                    data: $data->toDtoArray()
                )
            );

            Codefy::$PHP->flash->success(
                message: trans('Profile was updated successfully.'),
            );
        } catch (
            PDOException |
            CommandPropertyNotFoundException |
            \ReflectionException |
            UnresolvableCommandHandlerException |
            CommandCouldNotBeHandledException $e
        ) {
            Codefy::$PHP->flash->error(
                message: trans('Could not update the profile.'),
            );
            FileLoggerFactory::getLogger()->error(
                message: 'User update failed.',
                context: ['UserService' => 'updateUser()']
            );
        }
    }

    /**
     * @throws \ReflectionException
     * @throws \Exception
     */
    public function updatePassword(UpdateUserPasswordValidator $data): void
    {
        try {
            $this->commands->execute(
                command: new UpdateUserPasswordCommand(
                    data: $data->toDtoArray()
                )
            );

            Codefy::$PHP->flash->success(
                message: trans('Password was updated successfully.'),
            );
        } catch (
            PDOException |
            CommandPropertyNotFoundException |
            \ReflectionException |
            UnresolvableCommandHandlerException |
            CommandCouldNotBeHandledException $e
        ) {
            Codefy::$PHP->flash->error(
                message: trans('Password could not be updated. Please try again later.'),
            );
            FileLoggerFactory::getLogger()->error(
                message: 'Password update failed.',
                context: ['UserService' => 'updatePassword()']
            );
        }
    }

    /**
     * @throws \ReflectionException
     * @throws \Exception
     */
    public function deleteUser(DestroyUserValidator $data): void
    {
        try {
            $this->commands->execute(
                command: new DeleteUserCommand(
                    data: $data->toDtoArray()
                )
            );

            Codefy::$PHP->flash->success(
                message: trans('User was deleted.'),
            );
        } catch (
            PDOException |
            CommandPropertyNotFoundException |
            \ReflectionException |
            UnresolvableCommandHandlerException |
            CommandCouldNotBeHandledException $e
        ) {
            Codefy::$PHP->flash->error(
                message: trans('User could not be deleted. Please try again later.'),
            );
            FileLoggerFactory::getLogger()->error(
                message: 'User deletion failed.',
                context: ['UserService' => 'deleteUser()']
            );
        }
    }

    /**
     * @throws \ReflectionException
     * @throws \Exception
     */
    public function createAccount(RegisterUserValidator $data): bool
    {
        $account = $data->toDto();
        try {
            $this->publicRegistration->register(
                (string) $account->firstName,
                (string) $account->lastName,
                (string) $account->email,
                (string) $account->username,
                (string) $account->password,
                (string) $account->middleName,
            );

            Codefy::$PHP->flash->success(
                message: trans(
                    'Continue by signing in. If you already have a campus account, use its existing sign-in details. '
                    . 'Contact the institution if you need help.'
                ),
            );

            return true;
        } catch (PDOException) {
            Codefy::$PHP->flash->error(
                message: trans('Could not create account. Please try again later.'),
            );
            FileLoggerFactory::getLogger()->error(
                message: 'Account creation failed.',
                context: ['UserService' => 'createAccount()']
            );
        }

        return false;
    }
}
