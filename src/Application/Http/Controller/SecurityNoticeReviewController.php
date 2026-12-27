<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Command\ResolveSecurityNoticeCommand;
use Domain\User\Query\ResolvedSecurityNoticeQuery;
use Domain\User\Query\ReviewSecurityNoticeQuery;
use Domain\User\Query\UncertainSecurityNoticesQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

/** Operator review of uncertain account security notices. Responses are private and never cached. */
final readonly class SecurityNoticeReviewController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function index(ServerRequest $request): ResponseInterface
    {
        $after = $request->getQueryParams()['after'] ?? null;
        if ($after !== null && (!is_string($after) || strlen($after) > 40)) {
            throw new \InvalidArgumentException('Invalid list position.');
        }
        return $this->respond($this->queries->execute(new UncertainSecurityNoticesQuery($after)));
    }

    public function review(ServerRequest $request, string $notice): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->respond($this->queries->execute(new ReviewSecurityNoticeQuery(
            new EntityId($notice),
            $f->integer('version', 1, 2147483646),
            $f->text('action', 16),
            $f->text('reason', 500),
        )));
    }

    public function confirm(ServerRequest $request, string $notice): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = new EntityId($notice);
        $version = $f->integer('version', 1, 2147483646);
        $action = $f->text('action', 16);
        $reason = $f->text('reason', 500);
        $operation = $f->id('operation_id');
        $this->commands->execute(new ResolveSecurityNoticeCommand(
            $id,
            $version,
            $action,
            $reason,
            $operation,
            $f->text('review_token', 8192),
        ));
        return $this->respond($this->queries->execute(new ResolvedSecurityNoticeQuery(
            $id,
            $version,
            $action,
            $reason,
            $operation,
        )));
    }

    private function respond(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store, max-age=0']);
    }
}
