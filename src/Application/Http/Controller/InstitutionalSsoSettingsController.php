<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\User\Command\SaveInstitutionalSsoSettingsCommand;
use Domain\User\Query\InstitutionalSsoSettingsQuery;
use Domain\User\Query\ReviewInstitutionalSsoSettingsQuery;
use Domain\User\Query\SavedInstitutionalSsoSettingsQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class InstitutionalSsoSettingsController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function view(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new InstitutionalSsoSettingsQuery()));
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
        return new JsonResponse($this->queries->execute(new ReviewInstitutionalSsoSettingsQuery(
            $provider,
            $f->integer('version'),
            $this->input($request),
            $f->text('reason', 500)
        )));
    }

    public function confirm(ServerRequest $request, string $provider): ResponseInterface
    {
        $f = FormInput::from($request);
        $values = [
            $provider,
            $f->integer('version'),
            $this->input($request),
            $f->text('reason', 500),
            $f->id('operation_id'),
            $f->text('review_token', 8192),
        ];
        $this->commands->execute(new SaveInstitutionalSsoSettingsCommand(...$values));
        return new JsonResponse($this->queries->execute(new SavedInstitutionalSsoSettingsQuery(...$values)));
    }
}
