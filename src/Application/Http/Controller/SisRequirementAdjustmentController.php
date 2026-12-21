<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\DegreeAudit\Command\CommitRequirementAdjustmentCommand;
use Domain\DegreeAudit\Query\CommittedRequirementAdjustmentQuery;
use Domain\DegreeAudit\Query\PlacementGroupsQuery;
use Domain\DegreeAudit\Query\PlacementWorkQuery;
use Domain\DegreeAudit\Query\ReplacementCourseVersionsQuery;
use Domain\DegreeAudit\Query\ReplacementCoursesQuery;
use Domain\DegreeAudit\Query\RequirementAdjustmentHistoryQuery;
use Domain\DegreeAudit\Query\RequirementAdjustmentPreviewQuery;
use Domain\DegreeAudit\Query\RequirementAdjustmentReceiptQuery;
use Domain\DegreeAudit\Query\RequirementAdjustmentRoutingQuery;
use Domain\DegreeAudit\Query\RequirementAdjustmentsQuery;
use Domain\DegreeAudit\Query\RequirementGrantReviewQuery;
use Domain\DegreeAudit\Query\RequirementRevokeReviewQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisRequirementAdjustmentController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function view(string $student, string $assignment, ?string $specialization = null): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new RequirementAdjustmentsQuery(
                new EntityId($student),
                new EntityId($assignment),
                $specialization === null ? null : new EntityId($specialization),
            )),
        );
    }
    public function routing(string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new RequirementAdjustmentRoutingQuery(new EntityId($student), new EntityId($assignment)),
        ));
    }
    public function preview(string $student, string $assignment, ?string $specialization = null): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new RequirementAdjustmentPreviewQuery(
                new EntityId($student),
                new EntityId($assignment),
                $specialization === null ? null : new EntityId($specialization),
            )),
        );
    }
    public function replacementCourses(
        ServerRequest $request,
        string $student,
        string $assignment,
        ?string $specialization = null,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new ReplacementCoursesQuery(
                new EntityId($student),
                new EntityId($assignment),
                $f->search("search", 80),
                $f->optionalId("after"),
                $specialization === null ? null : new EntityId($specialization),
            )),
        );
    }
    public function replacementVersions(
        ServerRequest $request,
        string $student,
        string $assignment,
        string $course,
        ?string $specialization = null,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new ReplacementCourseVersionsQuery(
                new EntityId($student),
                new EntityId($assignment),
                new EntityId($course),
                FormInput::from($request)->optionalText("cursor", 16384),
                $specialization === null ? null : new EntityId($specialization),
            )),
        );
    }
    public function placementGroups(
        ServerRequest $request,
        string $student,
        string $assignment,
        ?string $specialization = null,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new PlacementGroupsQuery(
                new EntityId($student),
                new EntityId($assignment),
                $f->id("course_id"),
                $f->id("course_version_id"),
                $specialization === null ? null : new EntityId($specialization),
            )),
        );
    }
    public function placementWork(
        ServerRequest $request,
        string $student,
        string $assignment,
        ?string $specialization = null,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new PlacementWorkQuery(
            new EntityId($student),
            new EntityId($assignment),
            FormInput::from($request)->id('course_id'),
            $specialization === null ? null : new EntityId($specialization),
        )));
    }
    public function review(
        ServerRequest $request,
        string $student,
        string $assignment,
        ?string $specialization = null,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        $d = is_array($body) ? $body["definition"] ?? null : null;
        if (!is_array($d) || array_is_list($d)) {
            throw new \InvalidArgumentException("Provide a student exception definition.");
        }
        return new JsonResponse(
            $this->queries->execute(new RequirementGrantReviewQuery(
                new EntityId($student),
                new EntityId($assignment),
                $d,
                $f->bodyText("reason"),
                $specialization === null ? null : new EntityId($specialization),
            )),
        );
    }
    public function revokeReview(
        ServerRequest $request,
        string $student,
        string $assignment,
        ?string $specialization = null,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new RequirementRevokeReviewQuery(
                new EntityId($student),
                new EntityId($assignment),
                $f->id("adjustment_id"),
                $f->bodyText("reason"),
                $specialization === null ? null : new EntityId($specialization),
            )),
        );
    }
    public function commit(
        ServerRequest $request,
        string $student,
        string $assignment,
        ?string $specialization = null,
    ): ResponseInterface {
        $values = [
            new EntityId($student),
            new EntityId($assignment),
            FormInput::from($request)->text("review_token", 32768),
            $specialization === null ? null : new EntityId($specialization),
        ];
        $this->commands->execute(new CommitRequirementAdjustmentCommand(...$values));
        return new JsonResponse($this->queries->execute(new CommittedRequirementAdjustmentQuery(...$values)));
    }
    public function receipt(
        ServerRequest $request,
        string $student,
        string $assignment,
        ?string $specialization = null,
    ): ResponseInterface {
        return new JsonResponse([
            'receipt' => $this->queries->execute(new RequirementAdjustmentReceiptQuery(
                new EntityId($student),
                new EntityId($assignment),
                FormInput::from($request)->id('operation_id'),
                $specialization === null ? null : new EntityId($specialization),
            )),
        ]);
    }

    public function history(
        ServerRequest $request,
        string $student,
        string $assignment,
        ?string $specialization = null,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new RequirementAdjustmentHistoryQuery(
                new EntityId($student),
                new EntityId($assignment),
                FormInput::from($request)->optionalText("cursor", 16384),
                $specialization === null ? null : new EntityId($specialization),
            )),
        );
    }
}
