<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Person\Service\ProfileUpdateRequestService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class ProfileUpdateRequestController
{
    public function __construct(private ProfileUpdateRequestService $service)
    {
    }
    public function mine(ServerRequest $request): ResponseInterface
    {
        return $this->page($request, FormInput::profileOwner($request), false);
    }
    public function staff(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->page($request, new EntityId($id), true);
    }
    public function mineIdentity(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->service->identity(FormInput::profileOwner($request), false));
    }
    public function staffIdentity(string $id): ResponseInterface
    {
        return new JsonResponse($this->service->identity(new EntityId($id), true));
    }
    private function page(ServerRequest $request, ?EntityId $person, bool $staff): ResponseInterface
    {
        $form = new FormInput($request->getQueryParams());
        $after = $form->optionalText('after', 26);
        $area = $form->optionalText('area', 20);
        return new JsonResponse($this->service->listing(
            $person,
            $staff,
            $form->boolean('finished'),
            $after === null || $after === '' ? null : new EntityId($after),
            $area === '' ? null : $area,
        ));
    }
    public function mineReceipts(ServerRequest $request): ResponseInterface
    {
        return $this->receipts($request, null);
    }

    public function staffReceipts(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->receipts($request, new EntityId($id));
    }

    private function receipts(ServerRequest $request, ?EntityId $person): ResponseInterface
    {
        $form = FormInput::from($request);
        $action = $form->optionalText('action', 12);
        $items = $this->service->receipts(
            $person ?? FormInput::profileOwner($request),
            $form->id('request_id'),
            $person !== null,
            $form->optionalText('area', 20),
            $action,
            $action === null ? null : $form->integer('version', 0, 1),
            $action === null ? null : $form->bodyText('message'),
        );
        return new JsonResponse(['items' => $items]);
    }

    public function create(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->service->request(
            new EntityId($id),
            $form->id('request_id'),
            $form->text('area', 20),
            $form->bodyText('message')
        ));
    }
    public function respond(ServerRequest $request, string $requestId): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->service->act(
            FormInput::profileOwner($request),
            new EntityId($requestId),
            false,
            'respond',
            $form->integer('version'),
            $form->bodyText('message')
        ));
    }
    public function resolve(ServerRequest $request, string $id, string $requestId): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->service->act(
            new EntityId($id),
            new EntityId($requestId),
            true,
            $form->text('action', 12),
            $form->integer('version'),
            $form->bodyText('message')
        ));
    }
}
