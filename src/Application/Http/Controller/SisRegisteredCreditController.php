<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\AcademicRecord\Command\CorrectRegisteredCreditCommand;
use Domain\AcademicRecord\Query\RegisteredCreditHistoryQuery;
use Domain\AcademicRecord\Query\RegisteredCreditQuery;
use Domain\AcademicRecord\Query\RegisteredCreditReceiptQuery;
use Domain\AcademicRecord\Query\RegisteredCreditReviewQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisRegisteredCreditController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function view(string $student, string $section, string $enrollment): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new RegisteredCreditQuery(
                new EntityId($student),
                new EntityId($section),
                new EntityId($enrollment),
            )),
        );
    }

    public function review(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new RegisteredCreditReviewQuery(
                new EntityId($student),
                new EntityId($section),
                new EntityId($enrollment),
                $f->integer("expected_version", 0),
                $f->integer("expected_position", 1),
                $f->integer("registered_milli", 0, 999999),
                $f->text("reason", 1000),
                $f->boolean("acknowledged"),
            )),
        );
    }

    public function confirm(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $operation = $f->id("operation_id");
        $this->commands->execute(new CorrectRegisteredCreditCommand(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            $operation,
            $f->integer("expected_version", 0),
            $f->integer("expected_position", 1),
            $f->integer("previous_registered_milli", 0, 2147483646),
            $f->integer("registered_milli", 0, 999999),
            $f->text("reason", 1000),
            $f->boolean("acknowledged"),
            $f->text("review_token", 8192),
        ));
        // The receipt read requires this actor's recorded correction and records nothing.
        return $this->receipt($student, $section, $enrollment, $operation->value);
    }

    public function receipt(string $student, string $section, string $enrollment, string $operation): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new RegisteredCreditReceiptQuery(
                new EntityId($student),
                new EntityId($section),
                new EntityId($enrollment),
                new EntityId($operation),
            )),
        );
    }

    public function history(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new RegisteredCreditHistoryQuery(
                new EntityId($student),
                new EntityId($section),
                new EntityId($enrollment),
                FormInput::from($request)->optionalText("cursor", 8192),
            )),
        );
    }
}
