<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Payments\Service\ProcessorStatementService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class ProcessorStatementController
{
    public function __construct(private ProcessorStatementService $service)
    {
    }

    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, [
            "Cache-Control" => "private, no-store",
        ]);
    }

    public function directory(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->service->directory(
                new FormInput($request->getQueryParams())->optionalId("after"),
            ),
        );
    }

    public function start(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json(
            $this->service->start(
                $f->id("connection_id"),
                $f->text("reference", 191),
            ),
        );
    }

    public function show(ServerRequest $request, string $id): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->service->show(
                new EntityId($id),
                array_key_exists("offset", $request->getQueryParams())
                    ? $f->integer("offset")
                    : 0,
            ),
        );
    }

    public function remove(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->json(
            $this->service->remove(
                new EntityId($id),
                FormInput::from($request)->integer("version"),
            ),
        );
    }
}
