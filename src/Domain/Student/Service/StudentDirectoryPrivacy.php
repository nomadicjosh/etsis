<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Service\StudentAccountService;
use Domain\Finance\ValueObject\AccountId;
use Domain\Office\Service\OfficeScope;
use Domain\Person\Repository\PersonProfileRepository;
use Domain\Person\Service\PersonProfileAccess;
use Domain\Person\Service\PhotoImportService;
use Domain\Person\Service\ProfileLedger;
use Domain\Person\Service\DirectoryPrivacyLedger;
use Domain\Person\ValueObject\ProfileFacts;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;

/** Curated staff awareness of existing records; absence of a flag never authorizes disclosure. */
final readonly class StudentDirectoryPrivacy
{
    public function __construct(
        private AdmissionsRepository $admissions,
        private StudentRecordRepository $students,
        private PersonProfileRepository $people,
        private ProfileLedger $profiles,
        private RestrictionLedger $restrictions,
        private DirectoryPrivacyLedger $choices,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private StudentAccountService $finance,
        private OfficeScope $offices,
    ) {
    }

    /** @return array<string, mixed> */
    public function holdSubject(EntityId $person): array
    {
        $actor = $this->placementActor();
        $this->admissions->person($person);
        $result = $this->linkedNotice($person);
        if ($this->placementActor()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $result;
    }

    public function photoImport(EntityId $person, PhotoImportService $imports): array
    {
        $actor = $imports->authorize();
        $this->requirePhotoReader($actor);
        $this->admissions->person($person);
        $result = $this->linkedNotice($person);
        if ($imports->authorize()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        $this->requirePhotoReader($actor);
        return $result;
    }

    /**
     * One person's notice from the profile requests worklist: person management (with its super-administrator
     * boundary) and student read for the same signed-in reader, rechecked after the read.
     *
     * @return array<string, mixed>
     */
    public function profileReview(EntityId $person, PersonProfileAccess $authorization): array
    {
        $actor = $authorization->actor();
        $authorization->person($actor, $person, true);
        $this->requirePhotoReader($actor);
        $result = $this->linkedNotice($person);
        $authorization->person($actor, $person, true);
        $this->requirePhotoReader($actor);
        return $result;
    }

    private function requirePhotoReader(EntityId $actor): void
    {
        if (
            $this->access->requirePermission('sis:student:read')->value !== $actor->value
            || $this->access->authenticatedUserId()->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
    }

    private function placementActor(): EntityId
    {
        $actor = $this->offices->actor();
        if (
            $this->access->requirePermission('sis:student:read')->value !== $actor->value
            || $this->offices->visibleIds() === []
            || $this->access->authenticatedUserId()->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    /** @return array<string, mixed> */
    public function applicant(EntityId $person): array
    {
        $actor = $this->admissionActor(true);
        return $this->transactions->run(function () use ($person, $actor): array {
            $this->admissions->person($person);
            $result = $this->linkedNotice($person);
            if ($this->admissionActor(true)->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            return $result;
        });
    }

    /** @return array<string, mixed> */
    public function application(EntityId $application): array
    {
        $actor = $this->admissionActor(false);
        return $this->transactions->run(function () use ($application, $actor): array {
            $person = $this->admissions->application($application)->personId;
            $result = $this->linkedNotice($person);
            if (
                $this->admissionActor(false)->value !== $actor->value
                || $this->admissions->application($application)->personId->value !== $person->value
            ) {
                throw new AccessDeniedException();
            }
            return ['application_id' => $application->value] + $result;
        });
    }

    /** @return array<string, mixed> */
    public function account(AccountId $account, ?EntityId $expectedStudent = null): array
    {
        $actor = $this->financeActor();
        return $this->transactions->run(function () use ($account, $expectedStudent, $actor): array {
            $budget = new HistoryReadBudget(maximumBytes: 4 * 1024 * 1024, maximumMilliseconds: 5000);
            $source = $this->finance->accountProfile($account, $budget);
            $student = $source->account->studentId();
            $person = $source->person->id;
            if ($expectedStudent !== null && $expectedStudent->value !== $student->value) {
                throw new AccessDeniedException();
            }
            $result = $this->read($student, $person);
            $current = $this->finance->accountProfile($account, $budget);
            $budget->checkTime();
            if (
                $current->account->studentId()->value !== $student->value
                || $current->person->id->value !== $person->value
                || $this->financeActor()->value !== $actor->value
            ) {
                throw new AccessDeniedException();
            }
            return ['account_id' => (string) $account] + $result;
        });
    }

    private function financeActor(): EntityId
    {
        $actor = $this->access->requirePermission('sis:finance:read');
        if (
            $this->access->requirePermission('sis:student:read')->value !== $actor->value
            || $this->access->authenticatedUserId()->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    /** @return array<string, mixed> */
    private function linkedNotice(EntityId $person): array
    {
        $student = $this->admissions->studentForPerson($person);
        if ($student === null) {
            $result = ['person_id' => $person->value, 'student_id' => null];
        } else {
            $result = $this->read($student, $person);
        }
        if ($this->admissions->studentForPerson($person)?->value !== $student?->value) {
            throw new AccessDeniedException();
        }
        return $result;
    }

    private function admissionActor(bool $personLookup): EntityId
    {
        $actor = $this->access->requirePermission('sis:admissions:manage');
        if (
            ($personLookup && $this->access->requirePermission('sis:person:manage')->value !== $actor->value)
            || $this->access->requirePermission('sis:student:read')->value !== $actor->value
            || $this->access->authenticatedUserId()->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    public function read(EntityId $studentId, ?EntityId $expectedPerson = null): array
    {
        $actor = $this->access->requirePermission('sis:student:read');
        return $this->transactions->run(function () use ($studentId, $actor, $expectedPerson): array {
            $budget = new HistoryReadBudget(maximumBytes: 4 * 1024 * 1024, maximumMilliseconds: 5000);
            $this->students->lock($studentId);
            $student = $this->admissions->student($studentId);
            if ($expectedPerson !== null && $student->personId->value !== $expectedPerson->value) {
                throw new AccessDeniedException();
            }
            $this->people->lock($student->personId);
            $person = $this->admissions->person($student->personId);
            if (
                $this->access->requireOwnerOrPermission(
                    $person->ownerUserId,
                    'sis:student:read'
                )->value !== $actor->value
            ) {
                throw new AccessDeniedException();
            }
            $reference = $this->profiles->coreReference($person, $budget);
            $on = $this->clock->now();
            $snapshot = $this->restrictions->directorySnapshot($person->id, $on, $budget);
            $choice = $this->choices->load($person->id, $budget);
            $this->audit->record($actor, 'student.directory_privacy_read', $studentId);
            if (
                $this->access->requirePermission('sis:student:read')->value !== $actor->value
                || $this->access->authenticatedUserId()->value !== $actor->value
            ) {
                throw new AccessDeniedException();
            }
            $currentStudent = $this->admissions->student($studentId);
            $current = $this->admissions->person($student->personId);
            if (
                $currentStudent->personId->value !== $person->id->value
                || ProfileFacts::of($current) !== ProfileFacts::of($person)
                || $this->profiles->coreReference($current, $budget) !== $reference
                || $this->clock->now()->format('Y-m-d e') !== $on->format('Y-m-d e')
                || $this->restrictions->directorySnapshot($person->id, $on, $budget) !== $snapshot
                || DirectoryPrivacyLedger::reference($this->choices->load($person->id, $budget))
                    !== DirectoryPrivacyLedger::reference($choice)
            ) {
                throw new ConcurrentModificationException(
                    'The student privacy sources changed. Read the status again.'
                );
            }
            $budget->checkTime();
            if (
                $this->access->requirePermission('sis:student:read')->value !== $actor->value
                || $this->access->authenticatedUserId()->value !== $actor->value
            ) {
                throw new AccessDeniedException();
            }
            return [
                'student_id' => $studentId->value,
                ...($expectedPerson === null ? [] : ['person_id' => $person->id->value]),
                'name' => $person->givenName . ' ' . $person->familyName,
                'institutional_id' => $person->institutionalId->value,
                'status' => $choice->restricted()
                    ? 'restricted' : $snapshot['status'],
                'directory_sharing_restricted' => $person->directoryRestricted,
                'as_of' => $on->format('Y-m-d'),
                'timezone' => $on->getTimezone()->getName(),
            ];
        });
    }
}
