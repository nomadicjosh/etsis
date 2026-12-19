<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Person\Command\SaveEmergencyContactsCommand;
use Domain\Person\Query\EmergencyContactsQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PersonEmergencyContactsController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function mine(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new EmergencyContactsQuery(FormInput::profileOwner($request))),
        );
    }

    public function saveMine(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        $this->commands->execute(new SaveEmergencyContactsCommand(
            person: $form->id('person_id'),
            contacts: $this->contacts($request),
            version: $form->integer('version'),
        ));
        return new JsonResponse(['status' => 'saved']);
    }

    public function staff(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new EmergencyContactsQuery(new EntityId($id), true)));
    }

    public function saveStaff(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new SaveEmergencyContactsCommand(
            person: new EntityId($id),
            contacts: $this->contacts($request),
            version: FormInput::from($request)->integer('version'),
            staff: true,
        ));
        return new JsonResponse(['status' => 'saved']);
    }

    /** @return array<mixed> */
    private function contacts(ServerRequest $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['contacts'] ?? null)) {
            throw new InvalidArgumentException('Supply the emergency contact list.');
        }
        return $body['contacts'];
    }
}
