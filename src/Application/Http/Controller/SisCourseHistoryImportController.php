<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Import\Command\CorrectImportedCourseworkCommand;
use Domain\Import\Command\RejectImportedCourseHistoryCommand;
use Domain\Import\Command\StageImportReviewCommand;
use Domain\Import\Command\SubmitImportReviewCommand;
use Domain\Import\Command\VerifyImportedCourseHistoryJobCommand;
use Domain\Import\Command\VerifyImportedCourseHistoryStudentCommand;
use Domain\Import\Query\ImportedCourseHistoryQuery;
use Domain\Import\Query\ImportedCourseHistoryStudentQuery;
use Domain\Import\Query\ImportedCourseworkQuery;
use Domain\Import\Query\PreviewCourseHistoryImportQuery;
use Domain\Import\Query\StagedImportReviewQuery;
use Domain\Import\Query\SubmittedImportReviewQuery;
use Domain\Import\ValueObject\ImportReviewSecret;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

/** Course history import (phase 2): past grades and transfer credit, then staff verification of imported rows. */
final readonly class SisCourseHistoryImportController
{
    private const array TARGETS = ['course_history', 'transfer_history'];

    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function preview(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            throw new InvalidArgumentException(trans('Choose a course history CSV to review.'));
        }
        $target = $body['target'] ?? null;
        if (!is_string($target) || !in_array($target, self::TARGETS, true)) {
            throw new InvalidArgumentException(trans('Choose past course grades or transfer credit.'));
        }
        $mapping = $body['mapping'] ?? [];
        if (!is_array($mapping)) {
            throw new InvalidArgumentException(trans('Choose the course history field mapping.'));
        }
        foreach ($mapping as $field => $index) {
            if (!is_string($field) || !is_int($index)) {
                throw new InvalidArgumentException(trans('Choose valid CSV columns for the course history fields.'));
            }
        }
        // The service validates and normalizes this request on review and again in every server batch.
        $input = [
            'target' => $target,
            'source' => $body['source'] ?? null,
            'csv' => $body['csv'] ?? null,
            'mapping' => $mapping,
            'delimiter' => $body['delimiter'] ?? ',',
            'reason' => $body['reason'] ?? '',
            'mode' => $body['mode'] ?? 'add',
            'verify' => $body['verify'] ?? false,
            'choices' => $body['choices'] ?? [],
        ];
        $preview = $this->queries->execute(new PreviewCourseHistoryImportQuery($input));
        $id = EntityId::generate();
        $secret = ImportReviewSecret::generate();
        $this->commands->execute(new StageImportReviewCommand($id, $secret, $target, $input, $preview));
        return new JsonResponse($this->queries->execute(new StagedImportReviewQuery($id, $secret, $target, $preview)));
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
        return new JsonResponse($this->queries->execute(new ImportedCourseHistoryQuery(
            $state,
            self::id($query['job'] ?? null),
            self::id($query['student'] ?? null),
            self::id($query['after'] ?? null),
        )));
    }

    public function student(ServerRequest $request, string $id): ResponseInterface
    {
        $job = self::id($request->getQueryParams()['job'] ?? null);
        $query = new ImportedCourseHistoryStudentQuery(new EntityId($id), $job);
        return new JsonResponse($this->queries->execute($query));
    }

    public function verifyStudent(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $student = new EntityId($id);
        $body = $request->getParsedBody();
        $job = self::id(is_array($body) ? ($body['job'] ?? null) : null);
        $this->commands->execute(new VerifyImportedCourseHistoryStudentCommand(
            $student,
            $job,
            $form->integer('expected', 1, 200),
            $form->text('reason', 1000),
        ));
        return new JsonResponse($this->queries->execute(new ImportedCourseHistoryStudentQuery($student, $job)));
    }

    public function verifyJob(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $job = new EntityId($id);
        $this->commands->execute(new VerifyImportedCourseHistoryJobCommand(
            $job,
            $form->integer('expected', 1, 100),
            $form->text('reason', 1000),
        ));
        return new JsonResponse($this->queries->execute(new ImportedCourseHistoryQuery('unverified', $job)));
    }

    public function reject(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $this->commands->execute(new RejectImportedCourseHistoryCommand(
            new EntityId($id),
            $form->integer('version', 1, 1000000),
            $form->text('reason', 1000),
        ));
        return new JsonResponse($this->queries->execute(new ImportedCourseHistoryQuery('rejected')));
    }

    public function coursework(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ImportedCourseworkQuery(new EntityId($id))));
    }

    public function correct(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $record = new EntityId($id);
        $this->commands->execute(new CorrectImportedCourseworkCommand(
            $record,
            $form->integer('version', 1, 1000000),
            $form->integer('attempted_milli', 0, 999999),
            $form->text('grade', 40),
            $form->text('reason', 1000),
        ));
        return new JsonResponse($this->queries->execute(new ImportedCourseworkQuery($record)));
    }

    private static function id(mixed $value): ?EntityId
    {
        return is_string($value) && $value !== '' ? new EntityId($value) : null;
    }
}
