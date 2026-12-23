<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Office\Command\DelegateOfficeCommand;
use Domain\Office\Command\SaveOfficeCommand;
use Domain\Office\Query\OfficeChoicesQuery;
use Domain\Office\Query\OfficeDelegatesQuery;
use Domain\Office\Query\OfficeDelegationQuery;
use Domain\Office\Query\OfficePeopleQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisOfficeController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function choices(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OfficeChoicesQuery()));
    }

    public function save(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new SaveOfficeCommand(
            new EntityId($id),
            $f->text('code', 22),
            $f->text('name', 120),
            $f->requiredBoolean('active'),
            $f->integer('revision', -1, 1000000000)
        ));
        return new JsonResponse(['status' => 'saved']);
    }

    public function delegates(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OfficeDelegatesQuery(
            new EntityId($id),
            FormInput::from($request)->optionalId('after')
        )));
    }

    public function delegation(string $id, string $user): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OfficeDelegationQuery(new EntityId($id), new EntityId($user))));
    }

    public function delegate(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new DelegateOfficeCommand(
            new EntityId($id),
            $f->id('user_id'),
            $f->date('starts_on'),
            $f->requiredBoolean('active'),
            $f->integer('revision', -1, 1000000000),
            $f->optionalDate('ends_on')
        ));
        return new JsonResponse(['status' => 'saved']);
    }

    public function people(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OfficePeopleQuery(FormInput::from($request)->search())));
    }

    public function accounts(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OfficePeopleQuery(FormInput::from($request)->search(), true)));
    }
}
