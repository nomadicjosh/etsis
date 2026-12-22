<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Person\Command\CorrectPersonProfileCommand;
use Domain\Person\Command\SaveStaffContactCommand;
use Domain\Person\Query\PersonHistoryPageQuery;
use Domain\Person\Query\PersonProfileQuery;
use Domain\Person\Query\PersonProfileReceiptQuery;
use Domain\Person\Query\StaffContactQuery;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Command\ChangePersonAccountEmailCommand;
use Domain\User\Command\ChangePersonAccountPasswordCommand;
use Domain\User\Command\ChangePersonSignInCommand;
use Domain\User\Query\PersonAccountQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisPersonEditorController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function history(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new PersonHistoryPageQuery(
            new EntityId($id),
            $form->optionalInteger('after') ?? 0,
            $form->optionalInteger('through_version')
        )));
    }

    public function profile(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new PersonProfileQuery(new EntityId($id))));
    }

    public function profileReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $data = $request->getParsedBody();
        if ($form->has('submission') && !is_array($data['submission'])) {
            throw new \InvalidArgumentException('Supply the original profile correction.');
        }
        return new JsonResponse(['receipt' => $this->queries->execute(new PersonProfileReceiptQuery(
            new EntityId($id),
            $form->integer('version', 1, PersonProfileReceiptQuery::MAX_VERSION),
            $data['submission'] ?? null,
        ))]);
    }

    public function saveProfile(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new CorrectPersonProfileCommand(
            new EntityId($id),
            $f->text('given_name'),
            $f->text('family_name'),
            $f->boolean('directory_restricted', true),
            $f->text('revision', 64),
            $f->bodyText('reason'),
        ));

        return new JsonResponse(['status' => 'saved']);
    }

    public function account(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new PersonAccountQuery(new EntityId($id))));
    }

    public function contact(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new StaffContactQuery(new EntityId($id))));
    }

    public function saveContact(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        foreach (['preferred_name', 'phone', 'address'] as $key) {
            if (!is_array($body) || !is_string($body[$key] ?? null)) {
                throw new \InvalidArgumentException('Contact fields must be supplied.');
            }
        }
        $this->commands->execute(new SaveStaffContactCommand(
            new EntityId($id),
            $body['preferred_name'],
            $body['phone'],
            $body['address'],
            $f->integer('version')
        ));
        return new JsonResponse(['status' => 'saved']);
    }

    public function signIn(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $this->commands->execute(new ChangePersonSignInCommand(
            new EntityId($id),
            $form->requiredBoolean('sign_in_enabled'),
            $form->integer('version'),
            $form->id('operation_id'),
            $form->bodyText('reason')
        ));
        return new JsonResponse(['status' => 'saved']);
    }

    public function email(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(
            new ChangePersonAccountEmailCommand(new EntityId($id), $f->text('email'), $f->integer('version')),
        );

        return new JsonResponse(['status' => 'saved']);
    }

    public function password(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $password = $f->password();
        if (!hash_equals($password, $f->password('confirm_password'))) {
            throw new ValidationException([['field' => 'confirm_password', 'message' => 'The passwords must match.']]);
        }
        $body = $request->getParsedBody();
        $current = is_array($body) && isset($body['current_password']) ? $f->password('current_password') : null;
        $this->commands->execute(
            new ChangePersonAccountPasswordCommand(new EntityId($id), $password, $f->integer('version'), $current),
        );

        return new JsonResponse(['status' => 'saved']);
    }
}
