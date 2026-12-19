<?php

declare(strict_types=1);

namespace Domain\Admissions\Service;

use Domain\Admissions\AdmissionApplication;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Exception\InstitutionalIdUnavailableException;
use Domain\Person\Person;
use Domain\Person\Service\InstitutionalIdGenerator;
use Domain\Person\Service\ProfileLedger;
use Domain\Person\ValueObject\InstitutionalId;
use Domain\Person\ValueObject\ProfileCorrectionReason;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Student;

use function Codefy\Framework\Helpers\trans;

final readonly class AdmissionsService
{
    public function __construct(
        private AdmissionsRepository $repository,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private InstitutionalIdGenerator $identifiers,
        private AdmissionDecisionLedger $decisions,
        private ApplicationSubmissionService $submissions,
        private \Domain\Person\Service\ProfileLedger $profiles,
        private \Domain\Person\Repository\PersonProfileRepository $profileRows,
    ) {
    }

    public function createPerson(
        EntityId $ownerUserId,
        string $givenName,
        string $familyName,
        ?string $institutionalId = null,
    ): Person {
        $actor = $this->access->requirePermission("sis:person:manage");
        $assigned = $this->assignedId($institutionalId);
        $id = EntityId::generate();
        for ($attempt = 0; $attempt < 8; ++$attempt) {
            $person = new Person(
                $id,
                $ownerUserId,
                $givenName,
                $familyName,
                $assigned ?? $this->identifiers->next(),
            );
            try {
                $this->transactions->run(function () use ($person, $actor, $assigned): void {
                    if ($this->access->requirePermission('sis:person:manage')->value !== $actor->value) {
                        throw new \Domain\Shared\Exception\AccessDeniedException('The person creator changed.');
                    }
                    if ($assigned !== null) {
                        $this->access->requirePermission('sis:person:assign-id');
                    }
                    $this->repository->addPerson($person);
                    $this->profiles->create(
                        $person,
                        EntityId::generate(),
                        $actor,
                        \Domain\Person\Service\ProfileLedger::intent([
                            $person->id->value, $person->ownerUserId?->value,
                            $person->givenName, $person->familyName, $person->institutionalId->value,
                        ])
                    );
                    $this->audit->record($actor, "person.created", $person->id);
                    if ($this->access->requirePermission('sis:person:manage')->value !== $actor->value) {
                        throw new \Domain\Shared\Exception\AccessDeniedException('The person creator changed.');
                    }
                    if ($assigned !== null) {
                        $this->access->requirePermission('sis:person:assign-id');
                    }
                });

                return $person;
            } catch (InstitutionalIdUnavailableException $error) {
                if ($assigned !== null) {
                    throw $error;
                }
            }
        }
        throw new \RuntimeException("Unable to allocate an institutional ID.");
    }

    public function person(EntityId $id): Person
    {
        $this->access->authenticatedUserId();
        $person = $this->repository->person($id);
        $this->access->requireOwnerOrPermission($person->ownerUserId, "sis:person:manage");

        return $person;
    }

    public function personByInstitutionalId(string $value): Person
    {
        $this->access->requirePermission("sis:person:manage");

        return $this->repository->personByInstitutionalId(new InstitutionalId($value));
    }

    private function identityEditor(): EntityId
    {
        $actor = $this->access->requirePermission('sis:person:assign-id');
        if ($this->access->requirePermission('sis:person:manage')->value !== $actor->value) {
            throw new AccessDeniedException('The identity editor changed.');
        }
        return $actor;
    }

    public function institutionalIdReceipt(
        EntityId $id,
        int $version,
        #[\SensitiveParameter] ?array $submission = null,
    ): ?array {
        $actor = $this->identityEditor();
        $intent = null;
        if ($submission !== null) {
            if (
                ($submission['identity_version'] ?? null) !== $version - 1
                || !array_key_exists('institutional_id', $submission)
                || !is_string($submission['reason'] ?? null)
                || ($submission['institutional_id'] !== null && !is_string($submission['institutional_id']))
            ) {
                throw new \InvalidArgumentException('Supply the original institutional ID correction.');
            }
            $value = $submission['institutional_id'];
            $intent = ProfileLedger::intent([
                $version - 1,
                $value === null ? null : (new InstitutionalId($value))->value,
                ProfileCorrectionReason::normalize($submission['reason']),
            ]);
        }
        return $this->transactions->run(function () use ($id, $actor, $version, $intent): ?array {
            $this->profileRows->lock($id);
            $person = $this->repository->person($id);
            if ($person->ownerUserId === null || $this->identityEditor()->value !== $actor->value) {
                throw new AccessDeniedException('The identity editor or account changed.');
            }
            $receipt = $this->profiles->profileCorrection($person, $actor, $version, $intent, identification: true);
            if ($receipt !== null) {
                $this->audit->record($actor, 'person.institutional_id_receipt', $id);
            }
            $verified = $this->repository->person($id);
            if (
                $verified->ownerUserId?->value !== $person->ownerUserId->value ||
                $this->identityEditor()->value !== $actor->value
            ) {
                throw new AccessDeniedException('The identity editor or account changed.');
            }
            if ($receipt !== null) {
                $confirmed = $this->profiles->profileCorrection(
                    $verified,
                    $actor,
                    $version,
                    $intent,
                    identification: true,
                );
                if ($confirmed !== $receipt) {
                    throw new CorruptHistoryException();
                }
            }
            return $receipt;
        });
    }

    public function updateInstitutionalId(
        EntityId $id,
        ?string $value,
        int $expectedVersion,
        #[\SensitiveParameter] string $reason,
    ): Person {
        $actor = $this->identityEditor();
        $reason = ProfileCorrectionReason::normalize($reason);
        $assigned = $value === null ? null : new InstitutionalId($value);
        $intent = ProfileLedger::intent([$expectedVersion, $assigned?->value, $reason]);
        $operation = ProfileLedger::operation($id, $actor, $intent);
        for ($attempt = 0; $attempt < 8; ++$attempt) {
            try {
                return $this->transactions->run(function () use (
                    $id,
                    $assigned,
                    $expectedVersion,
                    $actor,
                    $reason,
                    $intent,
                    $operation,
                ): Person {
                    $this->profileRows->lock($id);
                    if ($this->identityEditor()->value !== $actor->value) {
                        throw new AccessDeniedException('The identity editor changed.');
                    }
                    $person = $this->repository->person($id);
                    if ($person->ownerUserId === null) {
                        throw new \DomainException('A person must have a sign-in account.');
                    }
                    $this->profiles->verify($person);
                    $receipt = $this->profiles->receipt($id, $operation, $actor, $intent);
                    if ($receipt !== null) {
                        return $receipt;
                    }
                    if ($person->identityVersion !== $expectedVersion) {
                        throw new ConcurrentModificationException("The person identity changed. Reload it.");
                    }
                    $changed = $person->withInstitutionalId($assigned ?? $this->identifiers->next());
                    if ($changed !== $person) {
                        $this->repository->saveInstitutionalId($changed, $expectedVersion);
                        $this->profiles->record($person, $changed, $operation, $actor, $intent, $reason);
                        $this->audit->record($actor, "person.institutional_id_changed", $id);
                        if ($this->identityEditor()->value !== $actor->value) {
                            throw new AccessDeniedException('The identity editor changed.');
                        }
                        $current = $this->repository->person($id);
                        $this->profiles->verify($current);
                        if ($current->identityVersion !== $changed->identityVersion) {
                            throw new ConcurrentModificationException('The identity changed during the correction.');
                        }
                    }

                    return $changed;
                });
            } catch (InstitutionalIdUnavailableException $error) {
                if ($assigned !== null) {
                    throw $error;
                }
            }
        }
        throw new \RuntimeException("Unable to allocate an institutional ID.");
    }

    /**
     * The person after this editor's institutional ID correction, read back by the correction's operation.
     * It repeats the correction's permissions and history checks and records nothing. Assigning the ID a
     * person already holds records nothing, so the unchanged identity is that correction's result.
     */
    public function institutionalIdCorrection(
        EntityId $id,
        ?string $value,
        int $expectedVersion,
        #[\SensitiveParameter] string $reason,
    ): Person {
        $actor = $this->identityEditor();
        $reason = ProfileCorrectionReason::normalize($reason);
        $assigned = $value === null ? null : new InstitutionalId($value);
        $intent = ProfileLedger::intent([$expectedVersion, $assigned?->value, $reason]);
        $operation = ProfileLedger::operation($id, $actor, $intent);
        return $this->transactions->run(function () use (
            $id,
            $assigned,
            $expectedVersion,
            $actor,
            $intent,
            $operation,
        ): Person {
            $this->profileRows->lock($id);
            if ($this->identityEditor()->value !== $actor->value) {
                throw new AccessDeniedException(trans('The identity editor changed.'));
            }
            $person = $this->repository->person($id);
            $this->profiles->verify($person);
            $receipt = $this->profiles->receipt($id, $operation, $actor, $intent);
            if ($receipt !== null) {
                return $receipt;
            }
            if (
                $assigned !== null && $person->identityVersion === $expectedVersion
                && $person->institutionalId->value === $assigned->value
            ) {
                return $person;
            }
            throw new ConcurrentModificationException(
                trans('The institutional ID correction was not recorded. Reload the person.'),
            );
        });
    }

    private function assignedId(?string $value): ?InstitutionalId
    {
        if ($value === null || trim($value) === "") {
            return null;
        }
        $this->access->requirePermission("sis:person:assign-id");

        return new InstitutionalId($value);
    }

    public function apply(
        EntityId $person,
        EntityId $program,
        EntityId $term,
        EntityId $application,
    ): AdmissionApplication {
        return $this->submissions->apply($application, $person, $program, $term);
    }

    /** @return array{application: AdmissionApplication, person: \Domain\Person\Person} */
    public function review(EntityId $id): array
    {
        $actor = $this->access->requirePermission("sis:admissions:manage");
        $route = $this->repository->application($id);
        return $this->transactions->run(function () use ($id, $route, $actor): array {
            $this->repository->lockPerson($route->personId);
            $this->repository->lockApplication($id);
            if ($this->access->requirePermission("sis:admissions:manage")->value !== $actor->value) {
                throw new \Domain\Shared\Exception\AccessDeniedException("The admissions actor changed.");
            }
            $application = $this->repository->application($id);
            if ($application->personId->value !== $route->personId->value) {
                throw new ConcurrentModificationException("The application changed. Reload it.");
            }
            $this->decisions->verify($application);
            return [
                "application" => $application,
                "person" => $this->repository->person($application->personId),
            ];
        });
    }

    public function linkedStudentForReview(EntityId $application, EntityId $person): ?EntityId
    {
        $actor = $this->access->requirePermission('sis:admissions:manage');
        if ($this->repository->application($application)->personId->value !== $person->value) {
            throw new AccessDeniedException();
        }
        try {
            $reader = $this->access->requirePermission('sis:student:read');
        } catch (AccessDeniedException) {
            return null;
        }
        $student = $this->repository->studentForPerson($person);
        if (
            $reader->value !== $actor->value
            || $this->access->requirePermission('sis:student:read')->value !== $actor->value
            || $this->repository->application($application)->personId->value !== $person->value
        ) {
            throw new AccessDeniedException();
        }
        return $student;
    }

    public function student(EntityId $studentId): Student
    {
        return $this->studentProfile($studentId)->student;
    }

    public function studentProfile(EntityId $studentId): \Domain\Student\Dto\StudentProfile
    {
        $this->access->authenticatedUserId();
        $student = $this->repository->student($studentId);
        $person = $this->repository->person($student->personId);
        $this->access->requireOwnerOrPermission($person->ownerUserId, "sis:student:read");

        return new \Domain\Student\Dto\StudentProfile($student, $person);
    }
}
