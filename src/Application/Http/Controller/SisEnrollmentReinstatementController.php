<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\ReinstateEnrollmentCommand;
use Domain\Registration\Query\EnrollmentReinstatementConfirmationQuery;
use Domain\Registration\Query\EnrollmentReinstatementReceiptQuery;
use Domain\Registration\Query\EnrollmentReinstatementReviewQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisEnrollmentReinstatementController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function review(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new EnrollmentReinstatementReviewQuery(
                new EntityId($student),
                new EntityId($section),
                new EntityId($enrollment),
                FormInput::from($request)->bodyText("reason"),
            )),
        );
    }

    public function receipt(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
        string $operation,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new EnrollmentReinstatementReceiptQuery(
                new EntityId($student),
                new EntityId($section),
                new EntityId($enrollment),
                new EntityId($operation),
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
        $arguments = [
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            $f->id("operation_id"),
            $f->text("revision", 64),
            $f->bodyText("reason"),
            $f->text("review_token", 8192),
        ];
        $this->commands->execute(new ReinstateEnrollmentCommand(...$arguments));
        return new JsonResponse($this->queries->execute(new EnrollmentReinstatementConfirmationQuery(...$arguments)));
    }
}
