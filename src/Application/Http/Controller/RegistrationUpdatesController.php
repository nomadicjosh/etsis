<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\DeleteRegistrationUpdateCommand;
use Domain\Registration\Command\MarkRegistrationUpdateReadCommand;
use Domain\Registration\Query\RegistrationUpdateQuery;
use Domain\Registration\Query\RegistrationUpdatesQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class RegistrationUpdatesController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        $include = $f->search("include_read", 1);
        if (!in_array($include, ["", "0", "1"], true)) {
            throw new InvalidArgumentException(
                "Choose whether to include read registration updates.",
            );
        }
        return new JsonResponse($this->queries->execute(new RegistrationUpdatesQuery(
            unreadOnly: $include !== "1",
            afterAt: $f->optionalText("after_at", 27),
            after: $f->optionalId("after"),
        )));
    }

    public function delete(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new DeleteRegistrationUpdateCommand(
            notice: new EntityId($id),
            revision: FormInput::from($request)->integer("revision", 1),
        ));
        return new JsonResponse(["deleted" => true]);
    }

    /** The waitlist outcome opens from the read notice, so the reply is the notice as it now stands. */
    public function read(ServerRequest $request, string $id): ResponseInterface
    {
        $notice = new EntityId($id);
        $this->commands->execute(new MarkRegistrationUpdateReadCommand(
            notice: $notice,
            revision: FormInput::from($request)->integer("revision", 1),
        ));
        return new JsonResponse($this->queries->execute(new RegistrationUpdateQuery($notice)));
    }
}
