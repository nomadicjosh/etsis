<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Catalog\Command\AssignCourseSubjectCommand;
use Domain\Catalog\Command\SaveSubjectCommand;
use Domain\Catalog\Query\CourseSubjectQuery;
use Domain\Catalog\Query\SubjectQuery;
use Domain\Catalog\Query\SubjectsQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisSubjectController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new SubjectsQuery($f->search(), $f->optionalId("after"))));
    }

    public function current(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(
            new SubjectQuery($f->optionalId("id"), $f->optionalText("code", 40)),
        ));
    }

    public function save(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = $f->optionalId("id");
        $newId = EntityId::generate();
        $this->commands->execute(new SaveSubjectCommand(
            $id,
            $newId,
            $f->text("code", 40),
            $f->text("title", 191),
            $f->requiredBoolean("active"),
            $f->optionalText("revision", 64),
        ));
        return new JsonResponse($this->queries->execute(new SubjectQuery($id ?? $newId))["subject"]);
    }

    public function showCourse(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CourseSubjectQuery(new EntityId($id))));
    }

    public function assign(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new AssignCourseSubjectCommand(
            new EntityId($id),
            $f->optionalId("subject_id"),
            $f->text("revision", 64),
        ));
        return new JsonResponse(["status" => "saved"]);
    }
}
