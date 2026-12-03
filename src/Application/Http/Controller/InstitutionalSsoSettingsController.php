<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\User\Service\InstitutionalSsoSettingsService;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class InstitutionalSsoSettingsController
{
    public function __construct(private InstitutionalSsoSettingsService $settings)
    {
    }

    public function view(): ResponseInterface
    {
        return new JsonResponse($this->settings->view());
    }

    private function input(ServerRequest $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['settings'] ?? null)) {
            throw new \InvalidArgumentException('Invalid settings form.');
        }
        return $body['settings'];
    }

    public function review(ServerRequest $request, string $provider): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->settings->review(
            $provider,
            $f->integer('version'),
            $this->input($request),
            $f->text('reason', 500)
        ));
    }

    public function confirm(ServerRequest $request, string $provider): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->settings->confirm(
            $provider,
            $f->integer('version'),
            $this->input($request),
            $f->text('reason', 500),
            $f->id('operation_id'),
            $f->text('review_token', 8192)
        ));
    }
}
