<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Payments\Service\StatementCertificationService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class StatementCertificationController
{
    public function __construct(private StatementCertificationService $service)
    {
    }

    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }

    public function show(ServerRequest $request, string $id): ResponseInterface
    {
        $query = $request->getQueryParams();
        return $this->json($this->service->show(
            new EntityId($id),
            array_key_exists('offset', $query) ? new FormInput($query)->integer('offset') : 0,
            new FormInput($query)->optionalInteger('revision')
        ));
    }

    private function values(FormInput $f): array
    {
        return [$f->id('id'), $f->integer('version'), $f->optionalId('statement_id'),
            $f->optionalInteger('statement_version'), $f->text('action', 10), $f->bodyText('reason'),
            $f->requiredBoolean('attested')];
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        return $this->json($this->service->review(...$this->values(FormInput::from($request))));
    }

    public function confirm(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->service->confirm(...[...$this->values($f),
            $f->id('operation_id'), $f->text('review_token', 8192)]));
    }
}
