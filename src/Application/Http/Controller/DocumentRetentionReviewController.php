<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\DecideDocumentRetentionCommand;
use Domain\Admissions\Command\SaveDocumentRetentionPolicyCommand;
use Domain\Admissions\Query\DecidedDocumentRetentionQuery;
use Domain\Admissions\Query\DocumentRetentionReviewQuery;
use Domain\Admissions\Query\ReviewDocumentRetentionQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

/** Uploaded document retention review: periods and review list. Responses are private and never cached. */
final readonly class DocumentRetentionReviewController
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
        return $this->respond($this->queries->execute(new DocumentRetentionReviewQuery($after)));
    }

    public function policy(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new SaveDocumentRetentionPolicyCommand(
            $f->integer('applicant_years', 0, 1000),
            $f->integer('student_years', 0, 1000),
            $f->integer('version', 1, 2147483646),
        ));
        return $this->respond($this->queries->execute(new DocumentRetentionReviewQuery()));
    }

    public function review(ServerRequest $request, string $queue): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->respond($this->queries->execute(new ReviewDocumentRetentionQuery(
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
        $this->commands->execute(new DecideDocumentRetentionCommand(
            $id,
            $version,
            $action,
            $reason,
            $operation,
            $f->text('review_token', 8192),
            $years,
        ));
        return $this->respond($this->queries->execute(new DecidedDocumentRetentionQuery(
            $id,
            $version,
            $action,
            $reason,
            $operation,
            $years,
        )));
    }

    private function respond(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store, max-age=0']);
    }
}
