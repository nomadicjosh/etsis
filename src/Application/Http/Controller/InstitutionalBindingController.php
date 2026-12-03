<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\InstitutionalBindingService;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class InstitutionalBindingController
{
    public function __construct(private InstitutionalBindingService $bindings)
    {
    }

    public function context(string $id): ResponseInterface
    {
        return new JsonResponse($this->bindings->context(new EntityId($id)));
    }

    private function input(ServerRequest $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['identity'] ?? null)) {
            throw new \InvalidArgumentException('Invalid identity form.');
        }
        return $body['identity'];
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->bindings->review(
            new EntityId($id),
            $f->integer('version'),
            $this->input($request),
            $f->text('reason', 500)
        ));
    }

    public function confirm(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->bindings->confirm(
            new EntityId($id),
            $f->integer('version'),
            $this->input($request),
            $f->text('reason', 500),
            $f->id('operation_id'),
            $f->text('review_token', 8192)
        ));
    }
}
