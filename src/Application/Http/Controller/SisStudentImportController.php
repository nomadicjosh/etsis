<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Import\Command\RejectImportedStudentCommand;
use Domain\Import\Command\StageImportReviewCommand;
use Domain\Import\Command\SubmitImportReviewCommand;
use Domain\Import\Command\VerifyImportedStudentCommand;
use Domain\Import\Command\VerifyImportedStudentJobCommand;
use Domain\Import\Query\ImportedStudentRecordQuery;
use Domain\Import\Query\ImportedStudentsQuery;
use Domain\Import\Query\PreviewStudentImportQuery;
use Domain\Import\Query\StagedImportReviewQuery;
use Domain\Import\Query\SubmittedImportReviewQuery;
use Domain\Import\ValueObject\ImportReviewSecret;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

/** Student history import (phase 1): reviewed import, then staff verification of each imported record. */
final readonly class SisStudentImportController
{
    private const string TARGET = 'students';

    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function preview(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            throw new InvalidArgumentException(trans('Choose a student CSV to review.'));
        }
        $mapping = $body['mapping'] ?? [];
        if (!is_array($mapping)) {
            throw new InvalidArgumentException(trans('Choose the student field mapping.'));
        }
        foreach ($mapping as $field => $index) {
            if (!is_string($field) || !is_int($index)) {
                throw new InvalidArgumentException(trans('Choose valid CSV columns for the student fields.'));
            }
        }
        // The service validates and normalizes this request on review and again in every server batch.
        $input = [
            'source' => $body['source'] ?? null,
            'csv' => $body['csv'] ?? null,
            'mapping' => $mapping,
            'delimiter' => $body['delimiter'] ?? ',',
            'reason' => $body['reason'] ?? '',
            'mode' => $body['mode'] ?? 'add',
            'choices' => $body['choices'] ?? [],
        ];
        $preview = $this->queries->execute(new PreviewStudentImportQuery($input));
        $id = EntityId::generate();
        $secret = ImportReviewSecret::generate();
        $this->commands->execute(new StageImportReviewCommand(
            $id,
            $secret,
            self::TARGET,
            $input,
            $preview,
        ));
        return new JsonResponse($this->queries->execute(new StagedImportReviewQuery(
            $id,
            $secret,
            self::TARGET,
            $preview,
        )));
    }

    public function commit(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $token = FormInput::from($request)->text('review_token', 4096);
        $this->commands->execute(new SubmitImportReviewCommand($token));
        return new JsonResponse($this->queries->execute(new SubmittedImportReviewQuery($token)));
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $state = is_string($query['state'] ?? null) ? $query['state'] : 'unverified';
        $job = is_string($query['job'] ?? null) && $query['job'] !== '' ? new EntityId($query['job']) : null;
        $after = is_string($query['after'] ?? null) && $query['after'] !== '' ? new EntityId($query['after']) : null;
        return new JsonResponse($this->queries->execute(new ImportedStudentsQuery($state, $job, $after)));
    }

    public function verify(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $record = new EntityId($id);
        $this->commands->execute(new VerifyImportedStudentCommand(
            $record,
            $form->integer('version', 1, 1000000),
            $form->text('reason', 1000),
        ));
        return new JsonResponse($this->queries->execute(new ImportedStudentRecordQuery($record)));
    }

    public function reject(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $record = new EntityId($id);
        $this->commands->execute(new RejectImportedStudentCommand(
            $record,
            $form->integer('version', 1, 1000000),
            $form->text('reason', 1000),
        ));
        return new JsonResponse($this->queries->execute(new ImportedStudentRecordQuery($record)));
    }

    public function verifyJob(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $job = new EntityId($id);
        $this->commands->execute(new VerifyImportedStudentJobCommand(
            $job,
            $form->integer('expected', 1, 100),
            $form->text('reason', 1000),
        ));
        return new JsonResponse($this->queries->execute(new ImportedStudentsQuery('unverified', $job)));
    }
}
