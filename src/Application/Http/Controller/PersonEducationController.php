<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Person\Service\EducationBackgroundService;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\AccessDeniedException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;
use InvalidArgumentException;

final readonly class PersonEducationController
{
    public function __construct(
        private EducationBackgroundService $service,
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
    public function mineReceipt(ServerRequest $request): ResponseInterface
    {
        return $this->receipt($request, null);
    }

    public function staffReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->receipt($request, new EntityId($id));
    }

    private function receipt(ServerRequest $request, ?EntityId $person): ResponseInterface
    {
        $form = FormInput::from($request);
        $version = $form->integer('version', 1, 2000);
        $action = $form->optionalText('action', 20);
        $submission = $action === null ? null : [
            'action' => $action,
            'entries' => $action === 'details_updated' ? $this->entries($request) : [],
            'entry_key' => $action === 'details_updated' ? '' : $form->text('entry_key', 40),
            'reason' => $this->reason($request),
        ];
        $expected = $person === null ? FormInput::profileOwner($request) : null;
        return new JsonResponse(['receipt' => $this->service->receipt($person, $version, $submission, $expected)]);
    }

    public function saveMine(ServerRequest $request): ResponseInterface
    {
        $version = $this->service->save(
            $this->entries($request),
            FormInput::from($request)->integer('version'),
            $this->reason($request),
            FormInput::profileOwner($request),
        );
        return new JsonResponse(['status' => 'saved', 'version' => $version]);
    }
    public function staff(string $id): ResponseInterface
    {
        $person = new EntityId($id);
        return new JsonResponse(['person_id' => $person->value] + $this->service->staffView($person));
    }
    public function saveStaff(ServerRequest $request, string $id): ResponseInterface
    {
        $version = $this->service->staffSave(
            new EntityId($id),
            $this->entries($request),
            FormInput::from($request)->integer('version'),
            $this->reason($request)
        );
        return new JsonResponse(['status' => 'saved', 'version' => $version]);
    }
    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (
            !is_array($body) || !is_string($body['entry_key'] ?? null)
            || !is_string($body['review_status'] ?? null)
        ) {
            throw new InvalidArgumentException('Choose an institution and review outcome.');
        }
        $version = $this->service->review(
            new EntityId($id),
            $body['entry_key'],
            $body['review_status'],
            FormInput::from($request)->integer('version'),
            $this->reason($request)
        );
        return new JsonResponse(['status' => 'saved', 'version' => $version]);
    }
    private function reason(ServerRequest $request): string
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_string($body['reason'] ?? '')) {
            throw new InvalidArgumentException('Supply the reason for this update.');
        }
        return $body['reason'] ?? '';
    }
    /** @return array<mixed> */
    private function entries(ServerRequest $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['entries'] ?? null)) {
            throw new InvalidArgumentException('Supply the institutions attended list.');
        }
        return $body['entries'];
    }
}
