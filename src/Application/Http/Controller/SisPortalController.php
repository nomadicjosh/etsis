<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Portal\Command\CreatePortalPostCommand;
use Domain\Portal\Query\PublishedPortalPostQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisPortalController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function create(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = EntityId::generate();
        $this->commands->execute(new CreatePortalPostCommand(
            $id,
            $f->text("kind", 12),
            $f->text("code", 80),
            $f->text("title"),
            $f->bodyText("content"),
        ));

        // A new portal post always starts as a draft.
        return new JsonResponse(["id" => $id->value, "status" => "draft"], 201);
    }

    public function show(string $code): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new PublishedPortalPostQuery($code)));
    }
}
