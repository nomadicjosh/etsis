<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Repository\PersonProfileRepository;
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
    ) {
    }

    public function read(EntityId $studentId): array
    {
        $actor = $this->access->requirePermission('sis:student:read');
        return $this->transactions->run(function () use ($studentId, $actor): array {
            $budget = new HistoryReadBudget(maximumBytes: 4 * 1024 * 1024, maximumMilliseconds: 5000);
            $this->students->lock($studentId);
            $student = $this->admissions->student($studentId);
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
