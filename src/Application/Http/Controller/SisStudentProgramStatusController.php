<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Command\ChangeStudentProgramStatusCommand;
use Domain\Student\Query\StudentProgramStatusChangeQuery;
use Domain\Student\Query\StudentProgramStatusHistoryQuery;
use Domain\Student\Query\StudentProgramStatusReceiptQuery;
use Domain\Student\Query\StudentProgramStatusReviewQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisStudentProgramStatusController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function review(ServerRequest $request, string $id, string $assignment): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(
                new StudentProgramStatusReviewQuery(
                    new EntityId($id),
                    new EntityId($assignment),
                    $f->requiredBoolean("active"),
                    $f->text("revision", 64),
                    $f->bodyText("reason"),
                ),
            ),
        );
    }

    public function commit(ServerRequest $request, string $id, string $assignment): ResponseInterface
    {
        $student = new EntityId($id);
        $pursuit = new EntityId($assignment);
        $token = FormInput::from($request)->text("review_token", 100000);
        $this->commands->execute(new ChangeStudentProgramStatusCommand($student, $pursuit, $token));
        return new JsonResponse(
            $this->queries->execute(new StudentProgramStatusChangeQuery($student, $pursuit, $token)),
        );
    }

    public function receipt(ServerRequest $request, string $id, string $assignment): ResponseInterface
    {
        $operation = FormInput::from($request)->id('operation_id');
        return new JsonResponse(
            [
                'receipt' => $this->queries->execute(
                    new StudentProgramStatusReceiptQuery(new EntityId($id), new EntityId($assignment), $operation),
                ),
            ],
            200,
            ['Cache-Control' => 'private, no-store'],
        );
    }

    public function history(ServerRequest $request, string $id, string $assignment): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new StudentProgramStatusHistoryQuery(
                    new EntityId($id),
                    new EntityId($assignment),
                    FormInput::from($request)->optionalText("cursor", 10000),
                ),
            ),
        );
    }
}
