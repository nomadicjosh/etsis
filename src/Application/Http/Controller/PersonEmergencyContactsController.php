<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Person\Service\EmergencyContactsService;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\AccessDeniedException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;
use InvalidArgumentException;

final readonly class PersonEmergencyContactsController
{
    public function __construct(
        private EmergencyContactsService $service,
        private PersonAccountRepository $people,
        private StudentAccess $access,
    ) {
    }
    public function mine(ServerRequest $request): ResponseInterface
    {
        $person = $this->people->findByUser($this->access->authenticatedUserId())
        ?? throw new AccessDeniedException('The account needs its person record.');
        $expected = FormInput::profileOwner($request) ?? $person->id;
        return new JsonResponse(['person_id' => $expected->value] + $this->service->view($expected));
    }
    public function saveMine(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        $this->service->save($this->contacts($request), $form->integer('version'), $form->id('person_id'));
        return new JsonResponse(['status' => 'saved']);
    }
    public function staff(string $id): ResponseInterface
    {
        $person = new EntityId($id);
        return new JsonResponse(['person_id' => $person->value] + $this->service->staffView($person));
    }
    public function saveStaff(ServerRequest $request, string $id): ResponseInterface
    {
        $this->service->staffSave(
            new EntityId($id),
            $this->contacts($request),
            FormInput::from($request)->integer('version')
        );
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
