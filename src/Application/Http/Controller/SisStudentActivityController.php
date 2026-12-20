<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Command\DecideStudentActivityCommand;
use Domain\Student\Query\StudentActivityDecisionQuery;
use Domain\Student\Query\StudentActivityHistoryQuery;
use Domain\Student\Query\StudentActivityReceiptQuery;
use Domain\Student\Query\StudentActivityReviewQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisStudentActivityController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new StudentActivityReviewQuery(
                new EntityId($id),
                $f->requiredBoolean("active"),
                $f->text("effective_on", 10),
                $f->bodyText("reason"),
                $f->text("revision", 64),
            )),
        );
    }

    public function commit(ServerRequest $request, string $id): ResponseInterface
    {
        $student = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 100000);
        $this->commands->execute(new DecideStudentActivityCommand($student, $token));
        return new JsonResponse($this->queries->execute(new StudentActivityDecisionQuery($student, $token)));
    }

    public function receipt(ServerRequest $request, string $id): ResponseInterface
    {
        $operation = FormInput::from($request)->id('operation_id');
        return new JsonResponse(
            ['receipt' => $this->queries->execute(new StudentActivityReceiptQuery(new EntityId($id), $operation))],
            200,
            ['Cache-Control' => 'private, no-store'],
        );
    }

    public function history(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new StudentActivityHistoryQuery(
                new EntityId($id),
                FormInput::from($request)->optionalText("cursor", 10000),
            )),
        );
    }
}
