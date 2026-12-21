<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\AcademicRecord\Command\CorrectRemovedAttemptCommand;
use Domain\AcademicRecord\Query\RemovedAttemptComparisonQuery;
use Domain\AcademicRecord\Query\RemovedAttemptCorrectionConfirmationQuery;
use Domain\AcademicRecord\Query\RemovedAttemptCorrectionHistoryQuery;
use Domain\AcademicRecord\Query\RemovedAttemptCorrectionLookupQuery;
use Domain\AcademicRecord\Query\RemovedAttemptCorrectionQuery;
use Domain\AcademicRecord\Query\RemovedAttemptCorrectionReceiptQuery;
use Domain\AcademicRecord\Query\RemovedAttemptCorrectionReviewQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisRemovedAttemptCorrectionController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function view(string $student, string $section, string $enrollment): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RemovedAttemptCorrectionQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
        )));
    }

    public function compare(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
    ): ResponseInterface {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new RemovedAttemptComparisonQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            $input->id('later_enrollment_id'),
            $input->boolean('later_removed'),
        )));
    }

    public function review(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
    ): ResponseInterface {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new RemovedAttemptCorrectionReviewQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            $input->integer('expected_version', 0),
            $input->integer('registered_milli', 0, 999999),
            $input->text('reason', 1000),
        )));
    }

    public function history(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new RemovedAttemptCorrectionHistoryQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            FormInput::from($request)->optionalText('cursor', 8192),
        )));
    }

    public function confirm(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
    ): ResponseInterface {
        $input = FormInput::from($request);
        $arguments = [
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            $input->id('operation_id'),
            $input->integer('expected_version', 0),
            $input->integer('registered_milli', 0, 999999),
            $input->text('reason', 1000),
            $input->text('review_token', 8192),
        ];
        $this->commands->execute(new CorrectRemovedAttemptCommand(...$arguments));
        return new JsonResponse($this->queries->execute(new RemovedAttemptCorrectionConfirmationQuery(...$arguments)));
    }

    public function findReceipt(ServerRequest $request, string $student): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RemovedAttemptCorrectionLookupQuery(
            new EntityId($student),
            FormInput::from($request)->id('operation_id'),
        )));
    }

    public function receipt(string $student, string $section, string $enrollment, string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RemovedAttemptCorrectionReceiptQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            new EntityId($operation),
        )));
    }
}
