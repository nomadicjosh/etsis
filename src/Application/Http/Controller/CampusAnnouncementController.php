<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Portal\Command\DeleteCampusAnnouncementCommand;
use Domain\Portal\Command\MarkCampusAnnouncementReadCommand;
use Domain\Portal\Query\CampusAnnouncementQuery;
use Domain\Portal\Query\CampusAnnouncementsQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class CampusAnnouncementController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $input = new FormInput($request->getQueryParams());
        $include = $input->search('include_read', 1);
        if (!in_array($include, ['', '0', '1'], true)) {
            throw new InvalidArgumentException('Choose whether to include read announcements.');
        }
        return new JsonResponse($this->queries->execute(
            new CampusAnnouncementsQuery($include !== '1', $input->optionalId('after'))
        ));
    }

    public function detail(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CampusAnnouncementQuery(new EntityId($id))));
    }

    public function delete(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new DeleteCampusAnnouncementCommand(
            new EntityId($id),
            FormInput::from($request)->integer('revision', 0, 2147483646)
        ));
        // Dismissal always answers this way, including a repeated dismissal of the same revision.
        return new JsonResponse(['deleted' => true]);
    }

    public function read(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        $this->commands->execute(new MarkCampusAnnouncementReadCommand(
            new EntityId($id),
            $input->integer('revision', 0, 2147483646)
        ));
        // Marking read always answers this way, including a repeated read of the same revision.
        return new JsonResponse(['unread' => false]);
    }
}
