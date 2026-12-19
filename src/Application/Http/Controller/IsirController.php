<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Aid\Service\IsirService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class IsirController
{
    public function __construct(private IsirService $service, private \Application\View\ActorNames $names)
    {
    }
    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }
    public function index(ServerRequest $request): ResponseInterface
    {
        return $this->json($this->service->page(new FormInput($request->getQueryParams())->optionalId('after')));
    }
    public function person(ServerRequest $request, string $person): ResponseInterface
    {
        return $this->json($this->service->personConflicts(
            new EntityId($person),
            new FormInput($request->getQueryParams())->optionalId('after')
        ));
    }

    public function show(string $id): ResponseInterface
    {
        $record = $this->service->show(new EntityId($id));
        if (is_array($record['history'] ?? null)) {
            $record['history'] = $this->names->attach($record['history']);
        }
        return $this->json($record);
    }
    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->service->review(
            new EntityId($id),
            $f->integer('version'),
            $f->text('action', 16),
            $f->text('choice', 191),
            $f->bodyText('reason'),
            $f->boolean('verified')
        ));
    }
    public function confirm(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->service->confirm(
            new EntityId($id),
            $f->integer('version'),
            $f->text('action', 16),
            $f->text('choice', 191),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192),
            $f->boolean('verified')
        ));
    }
}
