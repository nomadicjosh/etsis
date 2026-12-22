<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Communications\Command\ManageNotificationEmailJobCommand;
use Domain\Communications\Command\SaveNotificationEmailCommand;
use Domain\Communications\Query\NotificationEmailQuery;
use Domain\Person\Query\NotificationPreferencesOwnerQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class NotificationEmailController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function view(ServerRequest $request, ?string $id = null): ResponseInterface
    {
        $after = $request->getQueryParams()['after'] ?? null;
        return new JsonResponse($this->queries->execute(new NotificationEmailQuery(
            $this->person($id),
            $after === null ? null : new EntityId($after),
        )));
    }

    public function save(ServerRequest $request, ?string $id = null): ResponseInterface
    {
        $input = FormInput::from($request);
        $person = $this->person($id);
        $version = $input->integer('version', 0, 2147483646);
        $action = $input->text('action', 16);
        $this->commands->execute(match ($action) {
            'save' => new SaveNotificationEmailCommand($person, $version, $input->requiredBoolean('enabled')),
            'retry', 'cancel' => new ManageNotificationEmailJobCommand(
                $person,
                new EntityId($input->text('job', 26)),
                $version,
                $action === 'retry',
                $input->boolean('acknowledge_duplicate'),
            ),
            default => throw new \InvalidArgumentException(
                \Codefy\Framework\Helpers\trans('Choose a valid email delivery action.'),
            ),
        });
        return new JsonResponse($this->queries->execute(new NotificationEmailQuery($person)));
    }

    private function person(?string $id): EntityId
    {
        if ($id === null) {
            return $this->queries->execute(new NotificationPreferencesOwnerQuery());
        }
        return new EntityId($id);
    }
}
