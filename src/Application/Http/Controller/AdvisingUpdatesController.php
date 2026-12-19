<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Advising\Command\DeleteAdvisingUpdateCommand;
use Domain\Advising\Command\MarkAdvisingUpdateReadCommand;
use Domain\Advising\Query\AdvisingUpdateQuery;
use Domain\Advising\Query\AdvisingUpdatesQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AdvisingUpdatesController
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
                \Codefy\Framework\Helpers\trans('Choose whether to include read advising updates.'),
            );
        }
        return new JsonResponse($this->queries->execute(new AdvisingUpdatesQuery(
            unreadOnly: $include !== "1",
            afterAt: $f->optionalText("after_at", 27),
            after: $f->optionalId("after"),
        )));
    }

    public function delete(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new DeleteAdvisingUpdateCommand(
            notice: new EntityId($id),
            revision: FormInput::from($request)->integer("revision", 0, 2),
        ));
        return new JsonResponse(['deleted' => true]);
    }

    /** The check-in screen opens from the read notice, so the reply is the notice as it now stands. */
    public function read(ServerRequest $request, string $id): ResponseInterface
    {
        $notice = new EntityId($id);
        $this->commands->execute(new MarkAdvisingUpdateReadCommand(
            notice: $notice,
            revision: FormInput::from($request)->integer("revision", 0, 2),
        ));
        return new JsonResponse($this->queries->execute(new AdvisingUpdateQuery($notice)));
    }
}
