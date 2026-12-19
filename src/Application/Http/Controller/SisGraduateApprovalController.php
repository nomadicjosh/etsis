<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\DecideGraduateCourseApprovalCommand;
use Domain\Registration\Query\GraduateCourseApprovalConfirmationQuery;
use Domain\Registration\Query\GraduateCourseApprovalQuery;
use Domain\Registration\Query\GraduateCourseApprovalReceiptQuery;
use Domain\Registration\Query\GraduateCourseApprovalReviewQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisGraduateApprovalController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function view(ServerRequest $request, string $student, string $section): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new GraduateCourseApprovalQuery(
            new EntityId($student),
            new EntityId($section),
            $f->optionalId("pursuit_id"),
        )));
    }

    public function receipt(ServerRequest $request, string $student, string $section): ResponseInterface
    {
        $input = FormInput::from($request);
        return new JsonResponse([
            'receipt' => $this->queries->execute(new GraduateCourseApprovalReceiptQuery(
                new EntityId($student),
                new EntityId($section),
                $input->id('pursuit_id'),
                $input->id('operation_id'),
            )),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function review(ServerRequest $request, string $student, string $section): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new GraduateCourseApprovalReviewQuery(
            new EntityId($student),
            new EntityId($section),
            $f->id("pursuit_id"),
            $f->text("action", 32),
            $f->integer("version"),
            $f->bodyText("reason"),
        )));
    }

    public function confirm(ServerRequest $request, string $student, string $section): ResponseInterface
    {
        $f = FormInput::from($request);
        $arguments = [
            new EntityId($student),
            new EntityId($section),
            $f->id("pursuit_id"),
            $f->id("operation_id"),
            $f->text("action", 32),
            $f->integer("version"),
            $f->bodyText("reason"),
            $f->text("revision", 64),
            $f->text("effective_at", 27),
            $f->text("review_token", 8192),
        ];
        $this->commands->execute(new DecideGraduateCourseApprovalCommand(...$arguments));
        return new JsonResponse(
            $this->queries->execute(new GraduateCourseApprovalConfirmationQuery(...$arguments)),
        );
    }
}
