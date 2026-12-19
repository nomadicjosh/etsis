<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Person\Command\SavePersonAddressesCommand;
use Domain\Person\Query\PersonAddressesQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PersonAddressController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function mine(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new PersonAddressesQuery(FormInput::profileOwner($request))));
    }

    public function staff(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new PersonAddressesQuery(new EntityId($id), true)));
    }

    public function saveMine(ServerRequest $request): ResponseInterface
    {
        return $this->save($request);
    }

    public function saveStaff(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->save($request, new EntityId($id));
    }

    private function save(ServerRequest $request, ?EntityId $person = null): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['addresses'] ?? null)) {
            throw new \InvalidArgumentException('Supply the address list.');
        }
        $form = FormInput::from($request);
        $this->commands->execute(new SavePersonAddressesCommand(
            addresses: $body['addresses'],
            version: $form->integer('version'),
            staffPerson: $person,
            expectedOwner: $person === null ? $form->id('person_id') : null,
        ));
        return new JsonResponse(['status' => 'saved']);
    }
}
