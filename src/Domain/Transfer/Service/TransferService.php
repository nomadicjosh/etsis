<?php

declare(strict_types=1);

namespace Domain\Transfer\Service;

use DateTimeImmutable;
use DomainException;
use Domain\Shared\ValueObject\DateRange;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Repository\TransferRepository;
use Domain\Transfer\TransferEquivalency;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Transfer\Repository\TransferCatalogRepository;
use Domain\Transfer\ValueObject\TransferLabel;
use Domain\Transfer\ValueObject\TransferRevision;
use Domain\Transfer\ValueObject\TransferAwardRequest;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\ValidationException;

use function Codefy\Framework\Helpers\trans;

final readonly class TransferService
{
    public function __construct(
        private TransferRepository $repository,
        private RegistrationRepository $registration,
        private AdmissionsRepository $admissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private TransferCatalogRepository $catalog,
        private TransferCreditLedger $credits,
    ) {
    }

    public function addInstitution(string $code, string $name, ?EntityId $id = null): EntityId
    {
        $actor = $this->access->requirePermission("sis:transfer:manage");
        $label = new TransferLabel($code, $name, "name");
        $id ??= EntityId::generate();
        $this->transactions->run(function () use ($id, $label, $actor): void {
            $this->repository->addInstitution($id, $label->code, $label->title);
            $this->audit->record($actor, "transfer.institution_created", $id);
        });

        return $id;
    }

    public function addExternalCourse(
        EntityId $institution,
        string $code,
        string $title,
        ?EntityId $id = null,
    ): EntityId {
        $actor = $this->access->requirePermission("sis:transfer:manage");
        $label = new TransferLabel($code, $title);
        $id ??= EntityId::generate();
        $this->transactions->run(function () use ($id, $institution, $label, $actor): void {
            $this->catalog->lock("institutions", $institution);
            $this->repository->addExternalCourse($id, $institution, $label->code, $label->title);
            $this->audit->record($actor, "transfer.course_created", $id);
        });

        return $id;
    }

    public function equate(TransferEquivalency $equivalency): void
    {
        $actor = $this->access->requirePermission("sis:transfer:manage");
        $this->transactions->run(function () use ($equivalency, $actor): void {
            $this->catalog->lock("institutions", $equivalency->externalInstitutionId);
            $this->catalog->lock("external", $equivalency->externalCourseId);
            $this->catalog->lock("courses", $equivalency->institutionalCourseId);
            $this->repository->addEquivalency($equivalency);
            $this->audit->record($actor, "transfer.equated", $equivalency->id);
        });
    }

    public function award(TransferAwardRequest $request): EntityId
    {
        $actor = $this->access->requirePermission('sis:transfer:manage');
        $this->access->requirePermission('sis:student:read');

        try {
            return $this->transactions->run(function () use ($request, $actor): EntityId {
                $this->registration->lockStudent($request->student);
                $this->admissions->student($request->student);
                $this->awardActor($actor);
                $budget = new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
                $accepted = $this->credits->openingReceipt($request, $actor, $budget);
                if ($accepted === null) {
                    $initial = $this->catalog->get('equivalencies', $request->equivalencyId);
                    TransferCatalogLock::acquire($this->catalog, "equivalencies", $initial);
                    $reviewed = $this->catalog->get("equivalencies", $request->equivalencyId);
                    if (
                        !hash_equals(TransferRevision::of('equivalencies', $reviewed), $request->revision)
                        || array_any(
                            ['institution_id', 'external_course_id', 'course_id'],
                            static fn(string $field): bool => $reviewed[$field] !== $initial[$field]
                        )
                    ) {
                        throw new ConcurrentModificationException(
                            "The reviewed equivalency changed. Reload before awarding credit.",
                        );
                    }
                    if (!(bool) $reviewed["passes"]) {
                        throw new DomainException("A transfer award requires a passing grade.");
                    }
                    $equivalency = new TransferEquivalency(
                        $request->equivalencyId,
                        new EntityId($reviewed["institution_id"]),
                        new EntityId($reviewed["external_course_id"]),
                        new EntityId($reviewed["course_id"]),
                        new DateRange(
                            new DateTimeImmutable($reviewed["starts_on"]),
                            $reviewed["ends_on"] === null ? null : new DateTimeImmutable($reviewed["ends_on"]),
                        ),
                        $reviewed["minimum_grade_rank"],
                        $reviewed["credits_milli"],
                        $reviewed["awarded_grade"],
                    );
                    $equivalency->assertEligible($request->institution, $request->completedOn, $request->gradeRank);
                    $this->awardActor($actor);
                    $accepted = $this->credits->award($request, $equivalency, $reviewed, $actor, $budget);
                }
                $this->audit->record($actor, "transfer.awarded", $accepted->credit);
                $this->awardActor($actor);
                $this->credits->assertAcceptance($request->student, $accepted, $budget);
                if (
                    $accepted->newSources !== null && !hash_equals(
                        TransferRevision::of('equivalencies', $this->catalog->get(
                            'equivalencies',
                            $request->equivalencyId
                        )),
                        $request->revision,
                    )
                ) {
                    throw new ConcurrentModificationException(trans(
                        'The reviewed transfer setup changed during confirmation. Review the award again.'
                    ));
                }
                $this->awardActor($actor);

                return $accepted->credit;
            });
        } catch (HistoryReadLimitException) {
            $this->awardActor($actor);
            throw new ValidationException([
                ['field' => 'academic_history', 'message' => trans(
                    'This transfer award exceeds the bounded history limit and needs records-office review. '
                    . 'No partial award was accepted.'
                )],
            ]);
        }
    }

    /**
     * Read back the credit an original transfer award request accepted.
     *
     * Applies award's permission, student-lock and actor checks and its original-request replay
     * check. Records no audit or event; a request that was never accepted is not found.
     */
    public function awarded(TransferAwardRequest $request): EntityId
    {
        $actor = $this->access->requirePermission('sis:transfer:manage');
        $this->access->requirePermission('sis:student:read');

        try {
            return $this->transactions->run(function () use ($request, $actor): EntityId {
                $this->registration->lockStudent($request->student);
                $this->admissions->student($request->student);
                $this->awardActor($actor);
                $budget = new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
                $accepted = $this->credits->openingReceipt($request, $actor, $budget)
                    ?? throw new \Domain\Shared\Exception\RecordNotFoundException(
                        trans('The transfer award was not found.')
                    );
                $this->credits->assertAcceptance($request->student, $accepted, $budget);
                $this->awardActor($actor);

                return $accepted->credit;
            });
        } catch (HistoryReadLimitException) {
            $this->awardActor($actor);
            throw new ValidationException([
                ['field' => 'academic_history', 'message' => trans(
                    'This transfer award exceeds the bounded history limit and needs records-office review. '
                    . 'No partial award was accepted.'
                )],
            ]);
        }
    }

    /** @return list<array<string, mixed>> */
    public function transcript(EntityId $studentId, bool $staffOnly = false): array
    {
        $actor = $this->transcriptActor($studentId, $staffOnly);
        $rows = $this->repository->transcript($studentId);
        foreach ($rows as $credit) {
            if (($credit['student_id'] ?? null) !== $studentId->value) {
                throw new \Domain\Shared\Exception\AccessDeniedException();
            }
        }
        if ($this->transcriptActor($studentId, $staffOnly)->value !== $actor->value) {
            throw new \Domain\Shared\Exception\AccessDeniedException();
        }
        $rows = array_values(array_filter(
            $rows,
            static fn (array $row): bool => empty($row['continuing_education_only'])
        ));
        foreach ($rows as &$row) {
            unset($row['earned_ceus'], $row['continuing_education_only']);
        }
        unset($row);
        return $rows;
    }

    private function transcriptActor(EntityId $studentId, bool $staffOnly): EntityId
    {
        if ($staffOnly) {
            $actor = $this->access->requirePermission('sis:student:read');
            $this->admissions->student($studentId);
            return $actor;
        }
        $this->access->authenticatedUserId();
        $person = $this->admissions->person($this->admissions->student($studentId)->personId);
        return $this->access->requireOwnerOrPermission($person->ownerUserId, 'sis:student:read');
    }

    /** Curated choices require transfer/student access rather than catalog-edit authority.
     * @return array<string,mixed>
     */
    public function courseVersions(EntityId $equivalency, ?string $cursor = null): array
    {
        $actor = $this->access->requirePermission("sis:transfer:manage");
        $this->access->requirePermission("sis:student:read");
        $row = $this->catalog->get("equivalencies", $equivalency);
        $page = $this->credits->courseChoices(new EntityId($row["course_id"]), $cursor);
        $this->awardActor($actor);
        return $page + [
            'completed_through' => $this->credits->completedThrough(),
            'operation_id' => EntityId::generate()->value,
        ];
    }
    private function awardActor(EntityId $actor): void
    {
        $current = $this->access->requirePermission("sis:transfer:manage");
        if (
            $current->value !== $actor->value
            || $this->access->requirePermission('sis:student:read')->value !== $actor->value
            || $this->access->authenticatedUserId()->value !== $actor->value
        ) {
            throw new \Domain\Shared\Exception\AccessDeniedException("The transfer decision actor changed.");
        }
    }
}
