<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\DegreeAudit\Command\AssignStudentRequirementsCommand;
use Domain\DegreeAudit\Query\StudentRequirementChoicesQuery;
use Domain\DegreeAudit\Query\StudentRequirementsAssignmentQuery;
use Domain\DegreeAudit\Query\StudentRequirementsHistoryQuery;
use Domain\DegreeAudit\Query\StudentRequirementsQuery;
use Domain\DegreeAudit\Query\StudentRequirementsReceiptQuery;
use Domain\DegreeAudit\Query\StudentRequirementsReviewQuery;
use Domain\DegreeAudit\ValueObject\PursuitStart;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisStudentRequirementsController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function view(string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new StudentRequirementsQuery(new EntityId($student), new EntityId($assignment)),
        ));
    }

    public function choices(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new StudentRequirementChoicesQuery(
                new EntityId($student),
                new EntityId($assignment),
                FormInput::from($request)->optionalText("cursor", 16384),
            )),
        );
    }

    public function review(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new StudentRequirementsReviewQuery(
                new EntityId($student),
                new EntityId($assignment),
                $f->id("template_id"),
                $f->id("requirements_version_id"),
                new PursuitStart($f->text("pursuit_started_on", 10)),
                $f->bodyText("reason"),
            )),
        );
    }

    public function assign(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        $token = FormInput::from($request)->text("review_token", 32768);
        $this->commands->execute(
            new AssignStudentRequirementsCommand(new EntityId($student), new EntityId($assignment), $token),
        );
        return new JsonResponse($this->queries->execute(
            new StudentRequirementsAssignmentQuery(new EntityId($student), new EntityId($assignment), $token),
        ));
    }

    public function receipt(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse([
            'receipt' => $this->queries->execute(new StudentRequirementsReceiptQuery(
                new EntityId($student),
                new EntityId($assignment),
                FormInput::from($request)->id('operation_id'),
            )),
        ]);
    }

    public function history(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new StudentRequirementsHistoryQuery(
                new EntityId($student),
                new EntityId($assignment),
                FormInput::from($request)->optionalText("cursor", 16384),
            )),
        );
    }
}
