<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Transcript\Command\PublishTranscriptCalculationPolicyCommand;
use Domain\Transcript\Query\PublishedTranscriptCalculationPolicyQuery;
use Domain\Transcript\Query\ReviewTranscriptCalculationPolicyQuery;
use Domain\Transcript\Query\TranscriptCalculationLevelsQuery;
use Domain\Transcript\Query\TranscriptCalculationPolicyEditorQuery;
use Domain\Transcript\Query\TranscriptCalculationPolicyQuery;
use Domain\Transcript\Query\TranscriptCalculationProfileIdQuery;
use Domain\Transcript\Query\TranscriptCalculationPublicationReceiptQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class TranscriptCalculationPolicyController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function current(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TranscriptCalculationPolicyQuery()));
    }

    public function editor(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TranscriptCalculationPolicyEditorQuery()));
    }

    public function publicationReceipt(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new TranscriptCalculationPublicationReceiptQuery(FormInput::from($request)->id('publication_id')),
        ));
    }

    public function profileId(): ResponseInterface
    {
        return new JsonResponse(['id' => $this->queries->execute(new TranscriptCalculationProfileIdQuery())]);
    }

    public function levels(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(
            new TranscriptCalculationLevelsQuery($f->search(), $f->optionalId('after')),
        ));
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
        return new JsonResponse($this->queries->execute(new ReviewTranscriptCalculationPolicyQuery(
            $f->integer('version', 0, 2000),
            $this->definition($request),
            $f->bodyText('reason'),
        )));
    }

    public function confirm(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $values = [
            $f->id('operation_id'),
            $f->integer('version', 0, 2000),
            $this->definition($request),
            $f->bodyText('reason'),
            $f->text('revision', 64),
            $f->text('review_token', 8192),
        ];
        $this->commands->execute(new PublishTranscriptCalculationPolicyCommand(...$values));
        return new JsonResponse($this->queries->execute(new PublishedTranscriptCalculationPolicyQuery(...$values)), 201);
    }
}
