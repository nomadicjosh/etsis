<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\DeleteAdmissionUpdateCommand;
use Domain\Admissions\Command\MarkAdmissionUpdateReadCommand;
use Domain\Admissions\Query\AdmissionUpdateQuery;
use Domain\Admissions\Query\AdmissionUpdatesQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AdmissionUpdatesController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        $include = $f->search('include_read', 1);
        if (!in_array($include, ['', '0', '1'], true)) {
            throw new InvalidArgumentException('Choose whether to include read admission updates.');
        }
        return new JsonResponse($this->queries->execute(new AdmissionUpdatesQuery(
            unreadOnly: $include !== '1',
            afterAt: $f->optionalText('after_at', 32),
            after: $f->optionalId('after'),
        )));
    }

    /** Reports whether a newer revision than the one the owner reviewed is still unread. */
    public function read(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $notice = new EntityId($id);
        $application = $form->id('application_id');
        $revision = $form->integer('revision', 1);
        $this->commands->execute(new MarkAdmissionUpdateReadCommand(
            notice: $notice,
            application: $application,
            revision: $revision,
        ));
        $current = $this->queries->execute(new AdmissionUpdateQuery($notice));
        return new JsonResponse([
            'id' => $notice->value,
            'application_id' => $application->value,
            'revision' => $revision,
            'unread' => $current['unread'],
        ]);
    }

    public function detail(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmissionUpdateQuery(new EntityId($id))));
    }

    /** Echoes only the requested scope, including when the notice was already absent. */
    public function delete(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $notice = new EntityId($id);
        $application = $form->id('application_id');
        $revision = $form->integer('revision', 1);
        $this->commands->execute(new DeleteAdmissionUpdateCommand(
            notice: $notice,
            application: $application,
            revision: $revision,
        ));
        return new JsonResponse([
            'deleted' => true,
            'id' => $notice->value,
            'application_id' => $application->value,
            'revision' => $revision,
        ]);
    }
}
