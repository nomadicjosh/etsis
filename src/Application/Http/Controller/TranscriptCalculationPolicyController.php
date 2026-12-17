<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Transcript\Service\TranscriptCalculationPolicyService;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class TranscriptCalculationPolicyController
{
    public function __construct(private TranscriptCalculationPolicyService $service)
    {
    }

    public function current(): ResponseInterface
    {
        return new JsonResponse($this->service->current());
    }

    public function editor(): ResponseInterface
    {
        return new JsonResponse($this->service->editor());
    }

    public function publicationReceipt(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->service->publicationReceipt(FormInput::from($request)->id('publication_id')));
    }

    public function profileId(): ResponseInterface
    {
        return new JsonResponse(['id' => $this->service->profileId()->value]);
    }

    public function levels(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->service->levels($f->search(), $f->optionalId('after')));
    }

    private function definition(ServerRequest $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['definition'] ?? null)) {
            throw new \InvalidArgumentException(trans('Supply the complete transcript calculation profiles.'));
        }
        return $body['definition'];
    }

    public function review(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->service->review(
            $f->integer('version', 0, 2000),
            $this->definition($request),
            $f->bodyText('reason')
        ));
    }

    public function confirm(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->service->confirm(
            $f->id('operation_id'),
            $f->integer('version', 0, 2000),
            $this->definition($request),
            $f->bodyText('reason'),
            $f->text('revision', 64),
            $f->text('review_token', 8192)
        ), 201);
    }
}
