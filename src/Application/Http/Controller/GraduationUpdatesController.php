<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Graduation\Command\DeleteGraduationUpdateCommand;
use Domain\Graduation\Command\MarkGraduationUpdateReadCommand;
use Domain\Graduation\Query\GraduationUpdateQuery;
use Domain\Graduation\Query\GraduationUpdatesQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class GraduationUpdatesController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function detail(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GraduationUpdateQuery(new EntityId($id))));
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        $include = $f->search("include_read", 1);
        if (!in_array($include, ["", "0", "1"], true)) {
            throw new InvalidArgumentException(
                \Codefy\Framework\Helpers\trans_html("Choose whether to include read graduation notifications."),
            );
        }
        return new JsonResponse($this->queries->execute(new GraduationUpdatesQuery(
            unreadOnly: $include !== "1",
            afterAt: $f->optionalText("after_at", 27),
            after: $f->optionalId("after"),
        )));
    }

    public function delete(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new DeleteGraduationUpdateCommand(
            notice: new EntityId($id),
            revision: FormInput::from($request)->integer("revision", 0, 2147483647),
        ));
        return new JsonResponse(["deleted" => true]);
    }

    public function read(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new MarkGraduationUpdateReadCommand(
            notice: new EntityId($id),
            revision: FormInput::from($request)->integer("revision", 0, 2147483647),
        ));
        return new JsonResponse(["unread" => false]);
    }
}
