<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Command\CreateStudentHiatusCommand;
use Domain\Student\Command\EndStudentHiatusCommand;
use Domain\Student\Command\VoidStudentHiatusCommand;
use Domain\Student\Enum\HiatusCode;
use Domain\Student\Query\StudentHiatusesQuery;
use Domain\Student\Query\StudentHiatusHistoryQuery;
use Domain\Student\Query\StudentHiatusQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisHiatusController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function page(
        ServerRequest $request,
        string $student,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new StudentHiatusesQuery(
                new EntityId($student),
                FormInput::from($request)->optionalId("after"),
            )),
        );
    }

    public function create(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $id = $f->id("operation_id");
        $this->commands->execute(new CreateStudentHiatusCommand(
            $id,
            new EntityId($student),
            HiatusCode::parse($f->text("code", 8)),
            new DateRange($f->date("starts_on"), $f->optionalDate("ends_on")),
            $f->bodyText("note"),
        ));
        return new JsonResponse(["id" => $id->value], 201);
    }

    public function show(string $student, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new StudentHiatusQuery(new EntityId($student), new EntityId($id))),
        );
    }

    public function end(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $this->commands->execute(new EndStudentHiatusCommand(
            new EntityId($student),
            new EntityId($id),
            $f->id("operation_id"),
            $f->date("ends_on"),
            $f->text("revision", 64),
            $f->bodyText("note"),
        ));
        return new JsonResponse(["status" => "saved"]);
    }

    public function void(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $this->commands->execute(new VoidStudentHiatusCommand(
            new EntityId($student),
            new EntityId($id),
            $f->id("operation_id"),
            $f->text("revision", 64),
            $f->bodyText("note"),
        ));
        return new JsonResponse(["status" => "voided"]);
    }

    public function history(
        ServerRequest $request,
        string $student,
        string $id,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new StudentHiatusHistoryQuery(
                new EntityId($student),
                new EntityId($id),
                FormInput::from($request)->optionalId("after"),
            )),
        );
    }
}
