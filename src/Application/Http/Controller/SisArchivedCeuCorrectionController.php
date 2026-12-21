<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\AcademicRecord\Command\CorrectArchivedCeuAwardCommand;
use Domain\AcademicRecord\Query\ArchivedCeuAwardQuery;
use Domain\AcademicRecord\Query\ArchivedCeuCorrectionHistoryQuery;
use Domain\AcademicRecord\Query\ArchivedCeuCorrectionQuery;
use Domain\AcademicRecord\Query\ArchivedCeuCorrectionReceiptQuery;
use Domain\AcademicRecord\Query\ArchivedCeuCorrectionReviewQuery;
use Domain\AcademicRecord\Query\FindArchivedCeuCorrectionReceiptQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisArchivedCeuCorrectionController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function view(string $student, string $section, string $enrollment, string $award): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ArchivedCeuAwardQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            new EntityId($award),
        )));
    }

    public function review(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
        string $award,
    ): ResponseInterface {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ArchivedCeuCorrectionReviewQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            new EntityId($award),
            $input->integer('expected_version', 0),
            $input->integer('earned_milli', 0, 999999),
            $input->text('completed_on', 10),
            $input->text('reason', 1000),
        )));
    }

    public function confirm(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
        string $award,
    ): ResponseInterface {
        $input = FormInput::from($request);
        $arguments = [
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            new EntityId($award),
            $input->id('operation_id'),
            $input->integer('expected_version', 0),
            $input->integer('earned_milli', 0, 999999),
            $input->text('completed_on', 10),
            $input->text('reason', 1000),
            $input->text('review_token', 8192),
        ];
        $this->commands->execute(new CorrectArchivedCeuAwardCommand(...$arguments));
        // Reads back this actor's confirmed correction under the same checks; records nothing.
        return new JsonResponse($this->queries->execute(new ArchivedCeuCorrectionQuery(...$arguments)));
    }

    public function history(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
        string $award,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new ArchivedCeuCorrectionHistoryQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            new EntityId($award),
            FormInput::from($request)->optionalText('cursor', 8192),
        )));
    }

    public function findReceipt(ServerRequest $request, string $student): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new FindArchivedCeuCorrectionReceiptQuery(
            new EntityId($student),
            FormInput::from($request)->id('operation_id'),
        )));
    }

    public function receipt(
        string $student,
        string $section,
        string $enrollment,
        string $award,
        string $operation,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new ArchivedCeuCorrectionReceiptQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            new EntityId($award),
            new EntityId($operation),
        )));
    }
}
