<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Service\TranscriptDesignService;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class TranscriptDesignController
{
    public function __construct(private TranscriptDesignService $service)
    {
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->service->page(
                new FormInput($request->getQueryParams())->optionalId("after"),
            ),
        );
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->service->show(new EntityId($id)));
    }

    public function receipt(ServerRequest $request, string $id): ResponseInterface
    {
        $operation = FormInput::from($request)->id('operation_id');
        return new JsonResponse($this->service->receipt(new EntityId($id), $operation));
    }

    public function levels(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse(
            $this->service->levels(
                $f->optionalText("search", 80) ?? "",
                $f->optionalId("after"),
            ),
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
            $this->service->review(
                $f->optionalId("id"),
                $f->integer("version"),
                $this->definition($request),
                $f->text("reason", 1000),
            ),
        );
    }

    public function confirm(
        #[\SensitiveParameter] ServerRequest $request,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->service->confirm(
                $f->id("id"),
                $f->integer("version"),
                $this->definition($request),
                $f->text("reason", 1000),
                $f->id("operation_id"),
                $f->text("review_token", 8192),
            ),
            201,
        );
    }
}
