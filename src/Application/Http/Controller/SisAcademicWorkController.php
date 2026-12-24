<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\DegreeAudit\Query\AcademicCalculationsQuery;
use Domain\DegreeAudit\Query\AcademicInputVerificationQuery;
use Domain\DegreeAudit\Query\AcademicWorkPageQuery;
use Domain\DegreeAudit\Query\CombinedDegreeProgressQuery;
use Domain\DegreeAudit\Query\CourseGroupPlacementQuery;
use Domain\DegreeAudit\Query\CombinedDegreeProgressDocumentQuery;
use Domain\DegreeAudit\Query\DegreeAuditDocumentQuery;
use Domain\DegreeAudit\Query\DegreeProgressPreviewQuery;
use Domain\DegreeAudit\Query\RequirementMatchesQuery;
use Domain\DegreeAudit\ValueObject\AcademicInputStatus;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\TextResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisAcademicWorkController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function page(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new AcademicWorkPageQuery(
                new EntityId($student),
                new EntityId($assignment),
                FormInput::from($request)->optionalId("after"),
            )) + ['read_mode' => 'academic_work'],
        );
    }
    public function matches(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new RequirementMatchesQuery(
                new EntityId($student),
                new EntityId($assignment),
                FormInput::from($request)->optionalId("after"),
            )) + ['read_mode' => 'requirement_matches'],
        );
    }
    public function progress(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        $result = $this->queries->execute(
            new DegreeProgressPreviewQuery(new EntityId($student), new EntityId($assignment)),
        );
        if ($result["status"] === "inconsistent") {
            return new JsonResponse(
                [
                    "error" =>
                        "Degree progress could not be verified. Ask a registrar to review this record.",
                    "status" => "inconsistent",
                ],
                409,
            );
        }
        return new JsonResponse($result);
    }
    public function document(string $student, string $assignment): ResponseInterface
    {
        $bytes = $this->queries->execute(
            new DegreeAuditDocumentQuery(new EntityId($student), new EntityId($assignment)),
        );
        return new TextResponse($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="unofficial-degree-audit.pdf"',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
    /** One unofficial PDF of the degree and every selected specialization from the same combined read. */
    public function combinedDocument(string $student, string $assignment): ResponseInterface
    {
        $bytes = $this->queries->execute(
            new CombinedDegreeProgressDocumentQuery(new EntityId($student), new EntityId($assignment)),
        );
        return new TextResponse($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="unofficial-combined-degree-audit.pdf"',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
    public function combined(string $student, string $assignment): ResponseInterface
    {
        $result = $this->queries->execute(
            new CombinedDegreeProgressQuery(new EntityId($student), new EntityId($assignment)),
        );
        if ($result['status'] === 'inconsistent') {
            return new JsonResponse([
                'error' => 'Combined progress could not be verified. Ask a registrar to review this record.',
                'status' => 'inconsistent',
            ], 409);
        }
        return new JsonResponse([
            'review_scope' => hash('sha256', "degree-progress:{$student}:{$assignment}"),
        ] + $result);
    }
    public function allocation(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        $result = $this->queries->execute(
            new CourseGroupPlacementQuery(new EntityId($student), new EntityId($assignment)),
        );
        if ($result["status"] === "inconsistent") {
            return new JsonResponse(
                [
                    "error" =>
                        "Course-group placement could not be verified. Ask a registrar to review this record.",
                    "status" => "inconsistent",
                ],
                409,
            );
        }
        return new JsonResponse($result + [
            'student_id' => $student,
            'assignment_id' => $assignment,
            'read_mode' => 'course_group_placement',
        ]);
    }
    public function calculations(
        ServerRequest $request,
        string $student,
        string $assignment,
    ): ResponseInterface {
        $result = $this->queries->execute(
            new AcademicCalculationsQuery(new EntityId($student), new EntityId($assignment)),
        );
        if ($result["status"] === "inconsistent") {
            return new JsonResponse(
                [
                    "error" =>
                        "Credits and GPA could not be verified. Ask a registrar to review this record.",
                    "status" => "inconsistent",
                ],
                409,
            );
        }
        return new JsonResponse($result + ['student_id' => $student, 'assignment_id' => $assignment,
            'read_mode' => 'academic_calculations']);
    }
    public function verify(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        $result = $this->queries->execute(
            new AcademicInputVerificationQuery(new EntityId($student), new EntityId($assignment)),
        );
        if ($result->status === AcademicInputStatus::Inconsistent) {
            return new JsonResponse(
                [
                    "error" =>
                        "Academic records and their history could not be verified. " .
                        "Ask a registrar to review this record.",
                    "status" => $result->status->value,
                ],
                409,
            );
        }
        // Never serialize the internal snapshot: references include restricted early removals.
        return new JsonResponse([
            'student_id' => $student, 'assignment_id' => $assignment, 'read_mode' => 'academic_verification',
            "status" => $result->status->value,
            "current_record_count" =>
                $result->status === AcademicInputStatus::Limited ? null : count($result->items),
        ]);
    }
}
