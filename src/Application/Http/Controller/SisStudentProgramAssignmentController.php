<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Command\AssignStudentProgramCommand;
use Domain\Student\Command\ChangeStudentProgramCommand;
use Domain\Student\Query\AssignedStudentProgramQuery;
use Domain\Student\Query\ChangedStudentProgramQuery;
use Domain\Student\Query\StudentProgramAssignmentReceiptQuery;
use Domain\Student\Query\StudentProgramAssignmentReviewQuery;
use Domain\Student\Query\StudentProgramChangeReviewQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisStudentProgramAssignmentController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function receipt(ServerRequest $request, string $id): ResponseInterface
    {
        $operation = FormInput::from($request)->id('operation_id');
        return new JsonResponse(
            [
                'receipt' => $this->queries->execute(
                    new StudentProgramAssignmentReceiptQuery(new EntityId($id), $operation),
                ),
            ],
            200,
            ['Cache-Control' => 'private, no-store'],
        );
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(
                new StudentProgramAssignmentReviewQuery(
                    new EntityId($id),
                    $f->id("program_id"),
                    $f->id("entry_term_id"),
                    $f->text("revision", 64),
                    $f->bodyText("reason"),
                ),
            ),
        );
    }

    public function commit(ServerRequest $request, string $id): ResponseInterface
    {
        $student = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 100000);
        $this->commands->execute(new AssignStudentProgramCommand($student, $token));
        return new JsonResponse($this->queries->execute(new AssignedStudentProgramQuery($student, $token)), 201);
    }

    public function reviewChange(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(
                new StudentProgramChangeReviewQuery(
                    new EntityId($id),
                    $f->id('program_id'),
                    $f->id('entry_term_id'),
                    $f->text('revision', 64),
                    $f->bodyText('reason'),
                ),
            ),
        );
    }

    public function changeProgram(ServerRequest $request, string $id): ResponseInterface
    {
        $student = new EntityId($id);
        $token = FormInput::from($request)->text('review_token', 100000);
        $this->commands->execute(new ChangeStudentProgramCommand($student, $token));
        return new JsonResponse($this->queries->execute(new ChangedStudentProgramQuery($student, $token)), 201);
    }
}
