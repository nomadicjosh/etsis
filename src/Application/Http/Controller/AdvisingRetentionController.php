<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Advising\Command\DecideAdvisingRetentionCommand;
use Domain\Advising\Command\PlaceAdvisingLegalHoldCommand;
use Domain\Advising\Command\ReleaseAdvisingLegalHoldCommand;
use Domain\Advising\Command\SaveAdvisingRetentionPolicyCommand;
use Domain\Advising\Query\AdvisingRetentionQuery;
use Domain\Advising\Query\DecidedAdvisingRetentionQuery;
use Domain\Advising\Query\ReviewAdvisingRetentionQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

/** Advising record retention: period, review queue and legal holds. Responses are private and never cached. */
final readonly class AdvisingRetentionController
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
        return $this->respond($this->queries->execute(new AdvisingRetentionQuery($after)));
    }

    public function policy(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new SaveAdvisingRetentionPolicyCommand(
            $f->integer('years', 0, 1000),
            $f->integer('version', 1, 2147483646),
        ));
        return $this->respond($this->queries->execute(new AdvisingRetentionQuery()));
    }

    public function review(ServerRequest $request, string $queue): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->respond($this->queries->execute(new ReviewAdvisingRetentionQuery(
            new EntityId($queue),
            $f->integer('version', 1, 2147483646),
            $f->text('action', 16),
            $f->text('reason', 500),
            $f->optionalInteger('keep_years') ?? 0,
        )));
    }

    public function confirm(ServerRequest $request, string $queue): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = new EntityId($queue);
        $version = $f->integer('version', 1, 2147483646);
        $action = $f->text('action', 16);
        $reason = $f->text('reason', 500);
        $years = $f->optionalInteger('keep_years') ?? 0;
        $operation = $f->id('operation_id');
        $this->commands->execute(new DecideAdvisingRetentionCommand(
            $id,
            $version,
            $action,
            $reason,
            $operation,
            $f->text('review_token', 8192),
            $years,
        ));
        return $this->respond($this->queries->execute(new DecidedAdvisingRetentionQuery(
            $id,
            $version,
            $action,
            $reason,
            $operation,
            $years,
        )));
    }

    public function place(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new PlaceAdvisingLegalHoldCommand(
            $f->text('institutional_id', 32),
            $f->text('reason', 500),
            $f->id('operation_id'),
        ));
        return $this->respond($this->queries->execute(new AdvisingRetentionQuery()));
    }

    public function release(ServerRequest $request, string $hold): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new ReleaseAdvisingLegalHoldCommand(
            new EntityId($hold),
            $f->integer('version', 1, 2147483646),
            $f->text('reason', 500),
            $f->id('operation_id'),
        ));
        return $this->respond($this->queries->execute(new AdvisingRetentionQuery()));
    }

    private function respond(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store, max-age=0']);
    }
}
