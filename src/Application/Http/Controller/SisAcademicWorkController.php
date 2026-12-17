<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\DegreeAudit\Service\AcademicWorkService;
use Domain\DegreeAudit\Service\AcademicInputService;
use Domain\DegreeAudit\Service\AcademicCalculationService;
use Domain\DegreeAudit\Service\AcademicWorkMatchService;
use Domain\DegreeAudit\Service\StudentGroupAllocationService;
use Domain\DegreeAudit\Service\DegreeProgressService;
use Domain\DegreeAudit\ValueObject\AcademicInputStatus;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisAcademicWorkController
{
    public function __construct(
        private AcademicWorkService $service,
        private AcademicWorkMatchService $matches,
        private AcademicInputService $inputs,
        private AcademicCalculationService $calculations,
        private StudentGroupAllocationService $allocations,
        private DegreeProgressService $progress,
    ) {
    }

    public function page(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse(
            $this->service->page(
                new EntityId($student),
                new EntityId($assignment),
                FormInput::from($request)->optionalId("after"),
            ) + ['read_mode' => 'academic_work'],
        );
    }
    public function matches(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse(
            $this->matches->page(
                new EntityId($student),
                new EntityId($assignment),
                FormInput::from($request)->optionalId("after"),
            ) + ['read_mode' => 'requirement_matches'],
        );
    }
    public function progress(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        $result = $this->progress->preview(new EntityId($student), new EntityId($assignment));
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
    public function combined(string $student, string $assignment): ResponseInterface
    {
        $result = $this->progress->combined(new EntityId($student), new EntityId($assignment));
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
        $result = $this->allocations->preview(new EntityId($student), new EntityId($assignment));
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
        $result = $this->calculations->preview(new EntityId($student), new EntityId($assignment));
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
        $result = $this->inputs->collect(new EntityId($student), new EntityId($assignment));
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
