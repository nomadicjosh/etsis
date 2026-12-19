<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Command\DeleteTranscriptUpdateCommand;
use Domain\Transcript\Command\MarkTranscriptUpdateReadCommand;
use Domain\Transcript\Query\TranscriptRequestStatusQuery;
use Domain\Transcript\Query\TranscriptUpdateQuery;
use Domain\Transcript\Query\TranscriptUpdatesQuery;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class TranscriptUpdatesController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function detail(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TranscriptUpdateQuery(new EntityId($id))));
    }

    public function ownerRequestStatus(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TranscriptRequestStatusQuery(new EntityId($id))));
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        $include = $f->search("include_read", 1);
        if (!in_array($include, ["", "0", "1"], true)) {
            throw new InvalidArgumentException(
                \Codefy\Framework\Helpers\trans_html("Choose whether to include read transcript notifications."),
            );
        }
        return new JsonResponse($this->queries->execute(new TranscriptUpdatesQuery(
            unreadOnly: $include !== "1",
            afterAt: $f->optionalText("after_at", 27),
            after: $f->optionalId("after"),
        )));
    }

    public function delete(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new DeleteTranscriptUpdateCommand(
            notice: new EntityId($id),
            revision: FormInput::from($request)->integer("revision", 0, 2147483647),
        ));
        return new JsonResponse(["deleted" => true]);
    }

    public function read(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new MarkTranscriptUpdateReadCommand(
            notice: new EntityId($id),
            revision: FormInput::from($request)->integer("revision", 0, 2147483647),
        ));
        return new JsonResponse(["unread" => false]);
    }
}
