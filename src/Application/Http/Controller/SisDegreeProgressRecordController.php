<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\DegreeAudit\Command\RecordDegreeProgressCommand;
use Domain\DegreeAudit\Query\DegreeProgressRecordQuery;
use Domain\DegreeAudit\Query\DegreeProgressRecordReviewQuery;
use Domain\DegreeAudit\Query\DegreeProgressRecordsQuery;
use Domain\DegreeAudit\Query\RecordedDegreeProgressQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisDegreeProgressRecordController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function page(
        ServerRequest $request,
        string $student,
        string $assignment,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new DegreeProgressRecordsQuery(
                new EntityId($student),
                new EntityId($assignment),
                "staff",
                FormInput::from($request)->optionalId("after"),
            )),
        );
    }
    public function ownerPage(
        ServerRequest $request,
        string $student,
        string $assignment,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new DegreeProgressRecordsQuery(
                new EntityId($student),
                new EntityId($assignment),
                "owner",
                FormInput::from($request)->optionalId("after"),
            )),
        );
    }
    public function show(string $student, string $assignment, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new DegreeProgressRecordQuery(
                new EntityId($student),
                new EntityId($assignment),
                new EntityId($id),
                "staff",
            )),
        );
    }
    public function ownerShow(string $student, string $assignment, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new DegreeProgressRecordQuery(
                new EntityId($student),
                new EntityId($assignment),
                new EntityId($id),
                "owner",
            )),
        );
    }
    public function review(
        ServerRequest $request,
        string $student,
        string $assignment,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new DegreeProgressRecordReviewQuery(
                new EntityId($student),
                new EntityId($assignment),
                FormInput::from($request)->bodyText("reason"),
            )),
        );
    }
    public function confirm(
        ServerRequest $request,
        string $student,
        string $assignment,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $values = [
            new EntityId($student),
            new EntityId($assignment),
            $f->id("operation_id"),
            $f->text("revision", 64),
            $f->bodyText("reason"),
            $f->bodyText("review_token"),
        ];
        $this->commands->execute(new RecordDegreeProgressCommand(...$values));
        return new JsonResponse($this->queries->execute(new RecordedDegreeProgressQuery(...$values)));
    }
}
