<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Command\SelectStudentPrimaryProgramCommand;
use Domain\Student\Query\SelectedStudentPrimaryProgramQuery;
use Domain\Student\Query\StudentPrimaryProgramHistoryQuery;
use Domain\Student\Query\StudentPrimaryProgramReceiptQuery;
use Domain\Student\Query\StudentPrimaryProgramReviewQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisStudentPrimaryProgramController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(
                new StudentPrimaryProgramReviewQuery(
                    new EntityId($id),
                    $f->id("assignment_id"),
                    $f->text("revision", 64),
                    $f->bodyText("reason"),
                ),
            ),
        );
    }

    public function commit(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $student = new EntityId($id);
        $assignment = $f->id("assignment_id");
        $token = $f->text("review_token", 100000);
        $this->commands->execute(new SelectStudentPrimaryProgramCommand($student, $assignment, $token));
        return new JsonResponse(
            $this->queries->execute(new SelectedStudentPrimaryProgramQuery($student, $assignment, $token)),
        );
    }

    public function receipt(ServerRequest $request, string $id): ResponseInterface
    {
        $operation = FormInput::from($request)->id('operation_id');
        return new JsonResponse(
            [
                'receipt' => $this->queries->execute(
                    new StudentPrimaryProgramReceiptQuery(new EntityId($id), $operation),
                ),
            ],
            200,
            ['Cache-Control' => 'private, no-store'],
        );
    }

    public function history(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new StudentPrimaryProgramHistoryQuery(
                    new EntityId($id),
                    FormInput::from($request)->optionalText("cursor", 10000),
                ),
            ),
        );
    }
}
