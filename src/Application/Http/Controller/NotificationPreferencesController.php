<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Person\Service\NotificationPreferencesService;
use Domain\Person\ValueObject\NotificationPreferences;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class NotificationPreferencesController
{
    public function __construct(private NotificationPreferencesService $service)
    {
    }

    public function view(ServerRequest $request, ?string $id = null): ResponseInterface
    {
        return new JsonResponse($this->service->view($this->target($request, $id), ownerOnly: $id === null));
    }

    public function save(ServerRequest $request, ?string $id = null): ResponseInterface
    {
        $body = $request->getParsedBody();
        $values = is_array($body) ? $body["preferences"] ?? [] : [];
        if (!is_array($values)) {
            throw new \InvalidArgumentException(
                \Codefy\Framework\Helpers\trans_html("Choose valid notification preferences."),
            );
        }
        return new JsonResponse(
            $this->service->save(
                $this->target($request, $id),
                FormInput::from($request)->integer("revision", 0, 2147483646),
                new NotificationPreferences($values),
                ownerOnly: $id === null,
            ),
        );
    }

    private function target(ServerRequest $request, ?string $id): EntityId
    {
        if ($id !== null) {
            return new EntityId($id);
        }
        $person = $this->service->currentPerson();
        $expected = FormInput::profileOwner($request);
        if ($expected !== null && $expected->value !== $person->value) {
            throw new AccessDeniedException();
        }
        return $person;
    }
}
