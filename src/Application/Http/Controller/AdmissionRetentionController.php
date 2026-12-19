<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\ClassifyAdmissionDocumentCommand;
use Domain\Admissions\Command\PublishAdmissionRetentionPolicyCommand;
use Domain\Admissions\Query\AdmissionDocumentClassificationHistoryQuery;
use Domain\Admissions\Query\AdmissionDocumentClassificationQuery;
use Domain\Admissions\Query\AdmissionDocumentClassificationReviewQuery;
use Domain\Admissions\Query\AdmissionRetentionConfigurationQuery;
use Domain\Admissions\Query\AdmissionRetentionPoliciesQuery;
use Domain\Admissions\Query\AdmissionRetentionPolicyReviewQuery;
use Domain\Admissions\Query\PublishedAdmissionRetentionPolicyQuery;
use Domain\Admissions\ValueObject\AdmissionRetentionDefinition;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AdmissionRetentionController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function configuration(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmissionRetentionConfigurationQuery()));
    }

    public function policies(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $before = isset($query['before']) ? new FormInput($query)->integer('before') : null;
        return new JsonResponse($this->queries->execute(new AdmissionRetentionPoliciesQuery($before)));
    }

    private function definition(#[\SensitiveParameter] ServerRequest $request): AdmissionRetentionDefinition
    {
        $body = $request->getParsedBody();
        $definition = is_array($body) ? ($body['definition'] ?? null) : null;
        return AdmissionRetentionDefinition::fromArray(is_array($definition) ? $definition : []);
    }

    public function reviewPolicy(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AdmissionRetentionPolicyReviewQuery(
            $this->definition($request),
            $f->integer('revision'),
            $f->text('reason', 1000),
        )));
    }

    public function publishPolicy(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $decision = [
            $f->id('operation_id'),
            $this->definition($request),
            $f->integer('revision'),
            $f->text('reason', 1000),
            $f->text('review_token', 8192),
        ];
        $this->commands->execute(new PublishAdmissionRetentionPolicyCommand(...$decision));
        return new JsonResponse($this->queries->execute(new PublishedAdmissionRetentionPolicyQuery(...$decision)));
    }

    public function reviewClassification(
        #[\SensitiveParameter] ServerRequest $request,
        string $application,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AdmissionDocumentClassificationReviewQuery(
            new EntityId($application),
            new EntityId($id),
            $f->integer('version'),
            $f->id('category_id'),
            $f->text('reason', 1000),
        )));
    }

    public function classify(
        #[\SensitiveParameter] ServerRequest $request,
        string $application,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $decision = [
            new EntityId($application),
            new EntityId($id),
            $f->id('operation_id'),
            $f->integer('version'),
            $f->id('category_id'),
            $f->text('reason', 1000),
            $f->text('revision', 64),
            $f->text('review_token', 8192),
        ];
        $this->commands->execute(new ClassifyAdmissionDocumentCommand(...$decision));
        return new JsonResponse($this->queries->execute(new AdmissionDocumentClassificationQuery(...$decision)));
    }

    public function history(
        #[\SensitiveParameter] ServerRequest $request,
        string $application,
        string $id,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new AdmissionDocumentClassificationHistoryQuery(
            new EntityId($application),
            new EntityId($id),
            new FormInput($request->getQueryParams())->optionalId('before'),
        )));
    }
}
