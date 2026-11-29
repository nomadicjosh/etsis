<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Communications\Service\NotificationEmailService;
use Domain\Person\Service\NotificationPreferencesService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class NotificationEmailController
{
    public function __construct(
        private NotificationEmailService $service,
        private NotificationPreferencesService $people,
    ) {
    }

    public function view(ServerRequest $request, ?string $id = null): ResponseInterface
    {
        $after = $request->getQueryParams()['after'] ?? null;
        return new JsonResponse($this->service->view(
            $id === null ? $this->people->currentPerson() : new EntityId($id),
            $after === null ? null : new EntityId($after),
        ));
    }

    public function save(ServerRequest $request, ?string $id = null): ResponseInterface
    {
        $input = FormInput::from($request);
        $person = $id === null ? $this->people->currentPerson() : new EntityId($id);
        $version = $input->integer('version', 0, 2147483646);
        $action = $input->text('action', 16);
        return new JsonResponse(match ($action) {
            'save' => $this->service->save($person, $version, $input->requiredBoolean('enabled')),
            'retry', 'cancel' => $this->service->manage(
                $person,
                new EntityId($input->text('job', 26)), $version, $action === 'retry',
                $input->boolean('acknowledge_duplicate'),
            ),
            default => throw new \InvalidArgumentException(
                \Codefy\Framework\Helpers\trans('Choose a valid email delivery action.'),
            ),
        });
    }
}
