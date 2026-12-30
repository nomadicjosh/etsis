<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Import\Command\RejectImportedOpeningBalanceCommand;
use Domain\Import\Command\StageImportReviewCommand;
use Domain\Import\Command\SubmitImportReviewCommand;
use Domain\Import\Command\VerifyImportedOpeningBalanceJobCommand;
use Domain\Import\Command\VerifyImportedOpeningBalanceStudentCommand;
use Domain\Import\Query\ImportedOpeningBalancesQuery;
use Domain\Import\Query\ImportedOpeningBalanceStudentQuery;
use Domain\Import\Query\PreviewOpeningBalanceImportQuery;
use Domain\Import\Query\StagedImportReviewQuery;
use Domain\Import\Query\SubmittedImportReviewQuery;
use Domain\Import\ValueObject\ImportReviewSecret;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

/** Opening balance import (phase 3): each student's balance brought forward, then staff verification. */
final readonly class SisOpeningBalanceImportController
{
    private const string TARGET = 'opening_balances';

    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function preview(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            throw new InvalidArgumentException(trans('Choose an opening balance CSV to review.'));
        }
        $mapping = $body['mapping'] ?? [];
        if (!is_array($mapping)) {
            throw new InvalidArgumentException(trans('Choose the opening balance field mapping.'));
        }
        foreach ($mapping as $field => $index) {
            if (!is_string($field) || !is_int($index)) {
                throw new InvalidArgumentException(trans('Choose valid CSV columns for the opening balance fields.'));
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
            'verify' => $body['verify'] ?? false,
            'choices' => $body['choices'] ?? [],
            'currency' => $body['currency'] ?? '',
            'worksheet' => $body['worksheet'] ?? '',
            'counterpart' => $body['counterpart'] ?? '',
            'total_owed' => $body['total_owed'] ?? '',
            'total_credit' => $body['total_credit'] ?? '',
        ];
        $preview = $this->queries->execute(new PreviewOpeningBalanceImportQuery($input));
        $id = EntityId::generate();
        $secret = ImportReviewSecret::generate();
        $this->commands->execute(new StageImportReviewCommand($id, $secret, self::TARGET, $input, $preview));
        return new JsonResponse(
            $this->queries->execute(new StagedImportReviewQuery($id, $secret, self::TARGET, $preview)),
        );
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
        return new JsonResponse($this->queries->execute(new ImportedOpeningBalancesQuery(
            $state,
            self::id($query['job'] ?? null),
            self::id($query['student'] ?? null),
            self::id($query['after'] ?? null),
        )));
    }

    public function student(ServerRequest $request, string $id): ResponseInterface
    {
        $job = self::id($request->getQueryParams()['job'] ?? null);
        $query = new ImportedOpeningBalanceStudentQuery(new EntityId($id), $job);
        return new JsonResponse($this->queries->execute($query));
    }

    public function verifyStudent(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $student = new EntityId($id);
        $body = $request->getParsedBody();
        $job = self::id(is_array($body) ? ($body['job'] ?? null) : null);
        $this->commands->execute(new VerifyImportedOpeningBalanceStudentCommand(
            $student,
            $job,
            $form->integer('expected', 1, 50),
            $form->text('reason', 1000),
        ));
        return new JsonResponse($this->queries->execute(new ImportedOpeningBalanceStudentQuery($student, $job)));
    }

    public function verifyJob(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $job = new EntityId($id);
        $this->commands->execute(new VerifyImportedOpeningBalanceJobCommand(
            $job,
            $form->integer('expected', 1, 100),
            $form->text('reason', 1000),
        ));
        return new JsonResponse($this->queries->execute(new ImportedOpeningBalancesQuery('unverified', $job)));
    }

    public function reject(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $this->commands->execute(new RejectImportedOpeningBalanceCommand(
            new EntityId($id),
            $form->integer('version', 1, 1000000),
            $form->text('reason', 1000),
        ));
        return new JsonResponse($this->queries->execute(new ImportedOpeningBalancesQuery('rejected')));
    }

    private static function id(mixed $value): ?EntityId
    {
        return is_string($value) && $value !== '' ? new EntityId($value) : null;
    }
}
