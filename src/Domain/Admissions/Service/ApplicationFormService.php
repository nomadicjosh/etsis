<?php

declare(strict_types=1);

namespace Domain\Admissions\Service;

use Domain\Admissions\ApplicationForm;
use Domain\Admissions\Repository\ApplicationFormRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;
use DomainException;
use InvalidArgumentException;

final readonly class ApplicationFormService
{
    public function __construct(
        private ApplicationFormRepository $repository,
        private AdmissionsService $admissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private ApplicationSubmissionService $submissions,
    ) {
    }

    /** @return array{items:list<array<string,mixed>>,next_after:?string} */
    public function listing(string $search = '', string $state = 'all', ?EntityId $after = null): array
    {
        $this->access->requirePermission("sis:forms:manage");
        if (
            mb_strlen($search) > 80 || preg_match('/[\x00-\x1f\x7f]/', $search)
            || !in_array($state, ['all', 'draft', 'published', 'enabled'], true)
        ) {
            throw new InvalidArgumentException('Choose a valid form filter and a search of up to eighty characters.');
        }

        return $this->repository->listing(trim($search), $state, $after);
    }

    public function get(EntityId $id): ApplicationForm
    {
        $this->access->requirePermission("sis:forms:manage");

        return $this->repository->get($id);
    }

    /** @return list<array<string,mixed>> */
    public function levels(): array
    {
        $this->access->requirePermission('sis:forms:manage');
        return $this->repository->levels();
    }

    public function active(EntityId $program): ApplicationForm
    {
        $this->access->authenticatedUserId();

        return $this->repository->active($program);
    }

    /** @param list<array<string, mixed>> $fields */
    public function save(
        ?EntityId $id,
        ?EntityId $program,
        string $name,
        array $fields,
        ?int $version,
        ?EntityId $academicLevel = null,
        array $layout = [],
        ?EntityId $newId = null,
    ): ApplicationForm {
        return $this->transactions->run(function () use (
            $id,
            $program,
            $name,
            $fields,
            $version,
            $academicLevel,
            $layout,
            $newId,
        ): ApplicationForm {
            $actor = $this->access->requirePermission("sis:forms:manage");
            // A new form may arrive with the caller's identifier, so the saved form can be read back by it.
            $form = new ApplicationForm(
                $id ?? $newId ?? EntityId::generate(),
                $program,
                $name,
                $fields,
                'draft',
                $id === null ? 0 : $version + 1,
                $academicLevel,
                $layout,
            );
            if ($program !== null) {
                $this->repository->lockProgram($program);
            } else {
                $this->repository->lockLevel($form->targetId());
            }
            if ($this->access->requirePermission('sis:forms:manage')->value !== $actor->value) {
                throw new \Domain\Shared\Exception\AccessDeniedException('Access denied.');
            }
            if ($id === null && $newId !== null && $this->taken($newId)) {
                throw new ConcurrentModificationException('This form identifier has already been used.');
            }
            if ($id !== null) {
                $existing = $this->repository->get($id);
                if (
                    $existing->status !== "draft" ||
                    $existing->targetKind() !== $form->targetKind() ||
                    $existing->targetId()->value !== $form->targetId()->value ||
                    $version !== $existing->version
                ) {
                    throw new ConcurrentModificationException(
                        "Create a new revision for a published form, or reload the draft.",
                    );
                }
            }
            $this->repository->save($form, $id === null ? null : $version);
            $this->audit->record($actor, "admissions.form_saved", $form->id);

            return $form;
        });
    }

    public function publish(EntityId $id, int $version): void
    {
        $this->transactions->run(function () use ($id, $version): void {
            $actor = $this->access->requirePermission("sis:forms:publish");
            $form = $this->repository->get($id);
            if ($form->programId !== null) {
                $this->repository->lockProgram($form->programId);
            } else {
                $this->repository->lockLevel($form->targetId());
            }
            if ($this->access->requirePermission('sis:forms:publish')->value !== $actor->value) {
                throw new \Domain\Shared\Exception\AccessDeniedException('Access denied.');
            }
            $form = $this->repository->get($id);
            if ($form->version !== $version || $form->status !== "draft") {
                throw new ConcurrentModificationException("Reload the current draft before publishing.");
            }
            $this->repository->publish($form);
            $this->audit->record($actor, "admissions.form_published", $id);
        });
    }

    public function disable(EntityId $program, EntityId $expectedForm, bool $academicLevel = false): void
    {
        $this->transactions->run(function () use ($program, $expectedForm, $academicLevel): void {
            $actor = $this->access->requirePermission("sis:forms:publish");
            if ($academicLevel) {
                $this->repository->lockLevel($program);
            } else {
                $this->repository->lockProgram($program);
            }
            if ($this->access->requirePermission('sis:forms:publish')->value !== $actor->value) {
                throw new \Domain\Shared\Exception\AccessDeniedException('Access denied.');
            }
            if ($academicLevel) {
                $this->repository->disableLevel($program, $expectedForm);
            } else {
                $this->repository->disable($program, $expectedForm);
            }
            $this->audit->record($actor, "admissions.form_disabled", $program);
        });
    }

    /** @param array<string, mixed> $answers */
    public function submit(
        EntityId $submission,
        EntityId $formId,
        EntityId $person,
        EntityId $term,
        #[\SensitiveParameter] array $answers,
        ?EntityId $program = null,
    ): EntityId {
        return $this->submissions->submit($submission, $formId, $person, $term, $answers, $program);
    }

    /** @return array<string, mixed> */
    public function reviewApplication(EntityId $application): array
    {
        $actor = $this->access->requirePermission("sis:admissions:manage");
        $review = $this->admissions->review($application);
        $submission = $this->repository->submissionId($application);
        $review['labels'] = $this->repository->applicationLabels($application);
        $review['submission'] = $submission === null ? null : ['id' => $submission->value];
        $this->audit->record($actor, 'admissions.application_reviewed', $application);
        $student = $this->admissions->linkedStudentForReview($application, $review['person']->id);
        if ($this->access->requirePermission('sis:admissions:manage')->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        if ($student !== null) {
            $review['linked_student_id'] = $student->value;
        }
        return $review;
    }

    public function receipt(
        EntityId $submission,
        EntityId $person,
        #[\SensitiveParameter] ?array $expected = null,
    ): array {
        return $this->submissions->receipt($submission, $person, $expected);
    }

    /** @return array<string, mixed> */
    public function submission(EntityId $id): array
    {
        return $this->submissions->submission($id);
    }

    private function taken(EntityId $id): bool
    {
        try {
            $this->repository->get($id);
            return true;
        } catch (RecordNotFoundException) {
            return false;
        }
    }

    /** The application the caller's own submission created, as submit() returned it. */
    public function submittedApplication(EntityId $submission, EntityId $person): EntityId
    {
        return $this->submissions->submittedApplication($submission, $person);
    }
}
