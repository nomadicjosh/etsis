<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\DegreeAudit\Service\DegreeProgressService;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Service\StudentSpecializationService;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisStudentSpecializationController
{
    public function __construct(
        private StudentSpecializationService $service,
        private DegreeProgressService $progress,
    ) {
    }
    public function view(string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse($this->service->view(new EntityId($student), new EntityId($assignment)));
    }
    public function review(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['specialization_ids'] ?? null)) {
            throw new \InvalidArgumentException('Choose a specialization list.');
        }
        $ids = $body['specialization_ids'];
        if (!array_is_list($ids) || count($ids) > 100) {
            throw new \InvalidArgumentException('Choose a bounded specialization list.');
        }
        foreach ($ids as $id) {
            if (!is_string($id)) {
                throw new \InvalidArgumentException('Use specialization identities.');
            }
        }
        $f = FormInput::from($request);
        return new JsonResponse($this->service->review(
            new EntityId($student),
            new EntityId($assignment),
            $f->text('revision', 64),
            $ids,
            $f->bodyText('reason'),
        ));
    }
    public function commit(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse($this->service->commit(
            new EntityId($student),
            new EntityId($assignment),
            FormInput::from($request)->text('review_token', 32768),
        ));
    }
    public function receipt(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse([
            'receipt' => $this->service->receipt(
                new EntityId($student),
                new EntityId($assignment),
                FormInput::from($request)->id('operation_id'),
            ),
        ]);
    }

    public function history(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse($this->service->history(
            new EntityId($student),
            new EntityId($assignment),
            FormInput::from($request)->optionalText('cursor', 16384),
        ));
    }
    public function requirements(string $student, string $assignment, string $specialization): ResponseInterface
    {
        return new JsonResponse($this->service->assignedRequirements(
            new EntityId($student),
            new EntityId($assignment),
            new EntityId($specialization),
        ));
    }
    public function progress(string $student, string $assignment, string $specialization): ResponseInterface
    {
        $result = $this->progress->specialization(
            new EntityId($student),
            new EntityId($assignment),
            new EntityId($specialization),
        );
        if ($result['status'] === 'inconsistent') {
            return new JsonResponse([
                'error' => 'Specialization progress could not be verified. Ask a registrar to review this record.',
                'status' => 'inconsistent',
            ], 409);
        }
        return new JsonResponse($result + [
            'student_id' => $student, 'assignment_id' => $assignment, 'specialization_id' => $specialization,
        ]);
    }
    public function requirementChoices(
        ServerRequest $request,
        string $student,
        string $assignment,
        string $specialization,
    ): ResponseInterface {
        return new JsonResponse($this->service->requirementChoices(
            new EntityId($student),
            new EntityId($assignment),
            new EntityId($specialization),
            FormInput::from($request)->optionalText('cursor', 16384),
        ));
    }
    public function requirementReview(
        ServerRequest $request,
        string $student,
        string $assignment,
        string $specialization,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse($this->service->reviewRequirements(
            new EntityId($student),
            new EntityId($assignment),
            new EntityId($specialization),
            $f->text('revision', 64),
            $f->id('template_id'),
            $f->id('requirements_version_id'),
            $f->bodyText('reason'),
        ));
    }
    public function requirementCommit(
        ServerRequest $request,
        string $student,
        string $assignment,
        string $specialization,
    ): ResponseInterface {
        return new JsonResponse($this->service->assignRequirements(
            new EntityId($student),
            new EntityId($assignment),
            new EntityId($specialization),
            FormInput::from($request)->text('review_token', 32768),
        ));
    }
}
