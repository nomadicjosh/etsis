<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Command\PublishTranscriptLayoutCommand;
use Domain\Transcript\Query\PublishedTranscriptLayoutQuery;
use Domain\Transcript\Query\ReviewTranscriptLayoutQuery;
use Domain\Transcript\Query\TranscriptLayoutLevelsQuery;
use Domain\Transcript\Query\TranscriptLayoutQuery;
use Domain\Transcript\Query\TranscriptLayoutReceiptQuery;
use Domain\Transcript\Query\TranscriptLayoutsQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class TranscriptDesignController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new TranscriptLayoutsQuery(
                new FormInput($request->getQueryParams())->optionalId("after"),
            )),
        );
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TranscriptLayoutQuery(new EntityId($id))));
    }

    public function receipt(ServerRequest $request, string $id): ResponseInterface
    {
        $operation = FormInput::from($request)->id('operation_id');
        return new JsonResponse($this->queries->execute(new TranscriptLayoutReceiptQuery(new EntityId($id), $operation)));
    }

    public function levels(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse(
            $this->queries->execute(new TranscriptLayoutLevelsQuery(
                $f->optionalText("search", 80) ?? "",
                $f->optionalId("after"),
            )),
        );
    }

    private function definition(ServerRequest $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body["definition"] ?? null)) {
            throw new \InvalidArgumentException(
                \Codefy\Framework\Helpers\trans(
                    "Supply a complete transcript layout.",
                ),
            );
        }
        return $body["definition"];
    }

    public function review(
        #[\SensitiveParameter] ServerRequest $request,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new ReviewTranscriptLayoutQuery(
                $f->optionalId("id"),
                $f->integer("version"),
                $this->definition($request),
                $f->text("reason", 1000),
            )),
        );
    }

    public function confirm(
        #[\SensitiveParameter] ServerRequest $request,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $values = [
            $f->id("id"),
            $f->integer("version"),
            $this->definition($request),
            $f->text("reason", 1000),
            $f->id("operation_id"),
            $f->text("review_token", 8192),
        ];
        $this->commands->execute(new PublishTranscriptLayoutCommand(...$values));
        return new JsonResponse($this->queries->execute(new PublishedTranscriptLayoutQuery(...$values)), 201);
    }
}
