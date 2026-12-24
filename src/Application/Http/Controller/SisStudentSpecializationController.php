<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\DegreeAudit\Query\SpecializationProgressDocumentQuery;
use Domain\DegreeAudit\Query\SpecializationProgressQuery;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Command\AssignStudentSpecializationRequirementsCommand;
use Domain\Student\Command\SelectStudentSpecializationsCommand;
use Domain\Student\Query\StudentSpecializationHistoryQuery;
use Domain\Student\Query\StudentSpecializationReceiptQuery;
use Domain\Student\Query\StudentSpecializationRequirementAssignmentQuery;
use Domain\Student\Query\StudentSpecializationRequirementChoicesQuery;
use Domain\Student\Query\StudentSpecializationRequirementReviewQuery;
use Domain\Student\Query\StudentSpecializationRequirementsQuery;
use Domain\Student\Query\StudentSpecializationReviewQuery;
use Domain\Student\Query\StudentSpecializationSelectionQuery;
use Domain\Student\Query\StudentSpecializationsQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\TextResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisStudentSpecializationController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function view(string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new StudentSpecializationsQuery(new EntityId($student), new EntityId($assignment)),
        ));
    }

    public function review(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['specialization_ids'] ?? null)) {
            throw new \InvalidArgumentException(trans('Choose a specialization list.'));
        }
        $ids = $body['specialization_ids'];
        if (!array_is_list($ids) || count($ids) > 100) {
            throw new \InvalidArgumentException(trans('Choose a bounded specialization list.'));
        }
        foreach ($ids as $id) {
            if (!is_string($id)) {
                throw new \InvalidArgumentException(trans('Use specialization identities.'));
            }
        }
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new StudentSpecializationReviewQuery(
            new EntityId($student),
            new EntityId($assignment),
            $f->text('revision', 64),
            $ids,
            $f->bodyText('reason'),
        )));
    }

    public function commit(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        $token = FormInput::from($request)->text('review_token', 32768);
        $this->commands->execute(
            new SelectStudentSpecializationsCommand(new EntityId($student), new EntityId($assignment), $token),
        );
        return new JsonResponse($this->queries->execute(
            new StudentSpecializationSelectionQuery(new EntityId($student), new EntityId($assignment), $token),
        ));
    }

    public function receipt(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse([
            'receipt' => $this->queries->execute(new StudentSpecializationReceiptQuery(
                new EntityId($student),
                new EntityId($assignment),
                FormInput::from($request)->id('operation_id'),
            )),
        ]);
    }

    public function history(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new StudentSpecializationHistoryQuery(
            new EntityId($student),
            new EntityId($assignment),
            FormInput::from($request)->optionalText('cursor', 16384),
        )));
    }

    public function requirements(string $student, string $assignment, string $specialization): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new StudentSpecializationRequirementsQuery(
            new EntityId($student),
            new EntityId($assignment),
            new EntityId($specialization),
        )));
    }

    public function progress(string $student, string $assignment, string $specialization): ResponseInterface
    {
        $result = $this->queries->execute(new SpecializationProgressQuery(
            new EntityId($student),
            new EntityId($assignment),
            new EntityId($specialization),
        ));
        if ($result['status'] === 'inconsistent') {
            return new JsonResponse([
                'error' => trans(
                    'Specialization progress could not be verified. Ask a registrar to review this record.',
                ),
                'status' => 'inconsistent',
            ], 409);
        }
        return new JsonResponse($result + [
            'student_id' => $student, 'assignment_id' => $assignment, 'specialization_id' => $specialization,
        ]);
    }

    /** An unofficial PDF from the same authorized, audited specialization progress read. */
    public function progressDocument(string $student, string $assignment, string $specialization): ResponseInterface
    {
        $bytes = $this->queries->execute(new SpecializationProgressDocumentQuery(
            new EntityId($student),
            new EntityId($assignment),
            new EntityId($specialization),
        ));
        return new TextResponse($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="unofficial-specialization-audit.pdf"',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function requirementChoices(
        ServerRequest $request,
        string $student,
        string $assignment,
        string $specialization,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new StudentSpecializationRequirementChoicesQuery(
            new EntityId($student),
            new EntityId($assignment),
            new EntityId($specialization),
            FormInput::from($request)->optionalText('cursor', 16384),
        )));
    }

    public function requirementReview(
        ServerRequest $request,
        string $student,
        string $assignment,
        string $specialization,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new StudentSpecializationRequirementReviewQuery(
            new EntityId($student),
            new EntityId($assignment),
            new EntityId($specialization),
            $f->text('revision', 64),
            $f->id('template_id'),
            $f->id('requirements_version_id'),
            $f->bodyText('reason'),
        )));
    }

    public function requirementCommit(
        ServerRequest $request,
        string $student,
        string $assignment,
        string $specialization,
    ): ResponseInterface {
        $token = FormInput::from($request)->text('review_token', 32768);
        $arguments = [new EntityId($student), new EntityId($assignment), new EntityId($specialization), $token];
        $this->commands->execute(new AssignStudentSpecializationRequirementsCommand(...$arguments));
        return new JsonResponse(
            $this->queries->execute(new StudentSpecializationRequirementAssignmentQuery(...$arguments)),
        );
    }
}
