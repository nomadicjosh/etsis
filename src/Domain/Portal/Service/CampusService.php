<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Finance\Service\StudentAccountService;
use Domain\Finance\ValueObject\AccountId;
use Domain\Gradebook\Service\GradebookService;
use Domain\Portal\Repository\CampusRepository;
use Domain\Registration\Service\RegistrationService;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Service\TransferService;
use DomainException;
use InvalidArgumentException;

final readonly class CampusService
{
    public function __construct(
        private CampusRepository $repository,
        private StudentAccess $access,
        private RegistrationService $registration,
        private TransferService $transfers,
        private GradebookService $grades,
        private StudentAccountService $accounts,
        private MessageCipher $cipher,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private \Domain\Person\Service\PersonContactService $contacts,
        private \Domain\Registration\Service\RegistrationBatchService $registrations,
        private \Domain\AcademicRecord\Service\CeuRecordService $ceuRecords,
        private \Domain\ServiceFee\Service\FeeClearance $fees,
    ) {
    }

    /** @return array<string, mixed> */
    public function catalog(
        ?EntityId $term,
        string $search = "",
        ?EntityId $after = null,
        ?EntityId $courseId = null,
        ?EntityId $sectionId = null,
    ): array {
        if (mb_strlen($search) > 80 || preg_match('/[\x00-\x1f\x7f]/', $search)) {
            throw new InvalidArgumentException("Invalid catalog search.");
        }
        return $this->repository->sections($term, trim($search), $after, $courseId, $sectionId);
    }

    /** @return array<string, mixed> */
    public function publicData(): array
    {
        return [
            "terms" => $this->repository->terms(),
            "programs" => $this->repository->programs(),
            "news" => $this->repository->news(null),
        ];
    }

    /** @return array{items: list<array<string, mixed>>, next_after: ?string} */
    public function programs(string $search = "", ?EntityId $after = null): array
    {
        if (mb_strlen($search) > 80 || preg_match('/[\x00-\x1f\x7f]/', $search)) {
            throw new InvalidArgumentException("Invalid program search.");
        }
        $items = $this->repository->programs(trim($search), $after);
        return ["items" => $items, "next_after" => count($items) === 100 ? $items[99]["id"] : null];
    }

    /** @return list<array<string, mixed>> */
    public function news(bool $campus = false, ?EntityId $after = null): array
    {
        $owner = $campus ? $this->access->authenticatedUserId() : null;
        $news = $this->repository->news($owner, $after);
        if ($owner !== null && $this->access->authenticatedUserId()->value !== $owner->value) {
            throw new AccessDeniedException();
        }
        return $news;
    }

    /** @return array<string, mixed> */
    public function article(string $code, bool $campus = false): array
    {
        $owner = $campus ? $this->access->authenticatedUserId() : null;
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,79}$/D', $code) !== 1) {
            throw new InvalidArgumentException("Invalid article.");
        }
        $article = $this->repository->article($code, $owner);
        if ($owner !== null && $this->access->authenticatedUserId()->value !== $owner->value) {
            throw new AccessDeniedException();
        }
        return $article;
    }

    /** @return array<string, mixed> */
    public function me(): array
    {
        $user = $this->access->authenticatedUserId();
        $data = $this->repository->overview($user);
        $person = new EntityId($data["person"]["id"]);
        $data["contact"] = $this->contacts->view($person);
        $data["news"] = $this->repository->news($user);
        $data["transcript_requests"] = $this->repository->transcriptRequests($user);
        $data["request_id"] = EntityId::generate()->value;
        $data["payment_id"] = EntityId::generate()->value;
        foreach ($data["students"] as &$student) {
            $student["enrollments"] = $this->repository->enrollments(new EntityId($student["id"]));
        }
        unset($student);
        foreach ($data["accounts"] as &$account) {
            $statement = $this->accounts->account(new AccountId($account["id"]));
            $account["balance_minor"] = $statement->balance()->minor;
        }
        unset($account);
        return $data;
    }

    /** @return array{person_id: string, items: list<array<string, mixed>>} */
    public function applications(): array
    {
        return $this->repository->applications($this->access->authenticatedUserId());
    }

    /** @return array{person_id:string,contact:array{preferred_name:string,phone:string,address:string,version:int,mailing_managed:bool}} */
    public function currentContact(EntityId $person): array
    {
        return ["person_id" => $person->value, "contact" => $this->contacts->view($person)];
    }

    public function saveContact(string $preferredName, string $phone, string $address, int $version): void
    {
        $this->contacts->save($preferredName, $phone, $address, $version);
    }

    public function reviewRegistrationPlan(
        \Domain\Registration\ValueObject\RegistrationPlanSelection $selection,
    ): array {
        $this->repository->ownedStudent($this->access->authenticatedUserId(), $selection->student);
        return $this->registrations->reviewPlan($selection, false);
    }

    public function registerPlan(
        \Domain\Registration\ValueObject\RegistrationPlanSelection $selection,
        EntityId $operation,
        string $revision,
        #[\SensitiveParameter] string $token,
    ): array {
        $this->repository->ownedStudent($this->access->authenticatedUserId(), $selection->student);
        return $this->registrations->commitPlan($operation, $selection, $revision, $token, false);
    }

    /** @return array<string,mixed> */
    public function scheduleReceipt(EntityId $student, EntityId $operation): array
    {
        $this->repository->ownedStudent($this->access->authenticatedUserId(), $student);
        return $this->registrations->ownerPlanReceipt($student, $operation);
    }

    public function reviewRegistration(
        EntityId $student,
        EntityId $section,
        ?int $creditsMilli = null,
        \Domain\Registration\Enum\EnrollmentBasis $basis = \Domain\Registration\Enum\EnrollmentBasis::Standard,
        ?EntityId $assignment = null,
    ): array {
        $this->repository->ownedStudent($this->access->authenticatedUserId(), $student);
        return $this->registrations->review(
            new \Domain\Registration\ValueObject\RegistrationBatchSelection($section, $student)
                ->withCreditChoices($creditsMilli === null ? [] : [$student->value => $creditsMilli])
                ->withBasis($basis)
                ->withPursuitChoices($assignment === null ? [] : [$student->value => $assignment->value]),
            false,
        );
    }

    public function register(
        EntityId $student,
        EntityId $section,
        EntityId $operation,
        string $revision,
        #[\SensitiveParameter] string $token,
        ?int $creditsMilli = null,
        \Domain\Registration\Enum\EnrollmentBasis $basis = \Domain\Registration\Enum\EnrollmentBasis::Standard,
        ?EntityId $assignment = null,
    ): array {
        $this->repository->ownedStudent($this->access->authenticatedUserId(), $student);
        return $this->registrations->commit(
            $operation,
            new \Domain\Registration\ValueObject\RegistrationBatchSelection($section, $student)
                ->withCreditChoices($creditsMilli === null ? [] : [$student->value => $creditsMilli])
                ->withBasis($basis)
                ->withPursuitChoices($assignment === null ? [] : [$student->value => $assignment->value]),
            $revision,
            $token,
            false,
        );
    }

    /** @return array<string,mixed> */
    public function registrationReceipt(EntityId $student, EntityId $operation): array
    {
        $this->repository->ownedStudent($this->access->authenticatedUserId(), $student);
        return $this->registrations->ownerReceipt($student, $operation);
    }

    public function drop(EntityId $student, EntityId $section): void
    {
        $this->repository->ownedStudent($this->access->authenticatedUserId(), $student);
        $this->registration->drop($student, $section);
    }
    /** @return array<string, mixed> */
    public function reviewDrop(EntityId $student, EntityId $section): array
    {
        $this->repository->ownedStudent($this->access->authenticatedUserId(), $student);
        return $this->registration->reviewDrop($student, $section);
    }
    /** @return array<string, mixed> */
    public function dropReviewed(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        int $version,
        EntityId $operation,
        string $revision,
        string $effective,
    ): array {
        $this->repository->ownedStudent($this->access->authenticatedUserId(), $student);
        return $this->registration->dropReviewed(
            $student,
            $section,
            $enrollment,
            $version,
            $operation,
            $revision,
            $effective,
        );
    }
    /** @return array<string, mixed> */
    public function dropReceipt(EntityId $operation): array
    {
        $receipt = $this->registration->dropReceipt($operation);
        $this->repository->ownedStudent(
            $this->access->authenticatedUserId(),
            new EntityId($receipt["student_id"]),
        );
        return $receipt;
    }

    /** @return list<array<string, mixed>> */
    public function transcript(EntityId $student, bool $continuingEducation = false): array
    {
        $actor = $this->access->authenticatedUserId();
        return $this->transactions->run(function () use ($actor, $student, $continuingEducation): array {
            $this->repository->ownedStudent($actor, $student);
            $result = $continuingEducation
                ? $this->ceuRecords->record($student)
                : $this->transfers->transcript($student);
            $this->repository->ownedStudent($actor, $student);
            if ($this->access->authenticatedUserId()->value !== $actor->value) {
                throw new \Domain\Shared\Exception\AccessDeniedException();
            }
            return $result;
        });
    }

    /** @return list<array<string, mixed>> */
    public function scores(EntityId $student, EntityId $section): array
    {
        return $this->gradebookOverview($student, $section)['items'];
    }

    /** @return array<string, mixed> */
    public function gradebookOverview(EntityId $student, EntityId $section): array
    {
        $actor = $this->access->authenticatedUserId();
        return $this->transactions->run(function () use ($actor, $student, $section): array {
            $this->repository->ownedStudent($actor, $student);
            $result = $this->grades->scoreOverview($student, $section);
            $this->repository->ownedStudent($actor, $student);
            if ($this->access->authenticatedUserId()->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            return $result;
        });
    }

    /** Current working scores for the signed-in learner, not final grade or credit evidence. */
    public function sectionCoursework(EntityId $section): array
    {
        $actor = $this->access->authenticatedUserId();
        return $this->transactions->run(function () use ($actor, $section): array {
            $scope = $this->repository->ownedCourseworkSection($actor, $section);
            try {
                $result = $this->grades->scoreOverview(new EntityId($scope['student_id']), $section);
            } catch (DomainException | RecordNotFoundException) {
                throw new AccessDeniedException();
            }
            if (
                $scope !== $this->repository->ownedCourseworkSection($actor, $section) ||
                $this->access->authenticatedUserId()->value !== $actor->value
            ) {
                throw new AccessDeniedException();
            }
            $fields = array_flip(['title', 'earned_hundredths', 'possible_hundredths', 'bonus_hundredths',
                'excused', 'drop_protected', 'weight_hundredths', 'excluded', 'dropped', 'category_title',
                'category_weight_hundredths', 'category_drop_lowest']);
            $summary = $result['summary'];
            foreach (['excused_assignments', 'dropped_assignments', 'categories'] as $key) {
                if (isset($summary[$key])) {
                    $summary[$key] = array_map(
                        static fn (array $item): array => array_diff_key($item, array_flip([
                            'assignment_id', 'category_id', 'student_id', 'id',
                        ])),
                        $summary[$key],
                    );
                }
            }
            unset($summary['grade_policy_context']);
            return [
                'section_id' => $section->value,
                'section_code' => $scope['section_code'],
                'course_code' => $scope['course_code'],
                'items' => array_map(
                    static fn (array $row): array => array_intersect_key($row, $fields),
                    $result['items'],
                ),
                'summary' => $summary,
            ];
        });
    }

    /** @return array<string, mixed> */
    /** @return array<string, mixed> */
    public function accountOverview(): array
    {
        $user = $this->access->authenticatedUserId();
        return $this->transactions->run(function () use ($user): array {
            $data = $this->repository->accountOverview($user);
            $person = new EntityId($data['person_id']);
            $students = [];
            foreach ($data['students'] as $student) {
                $id = new EntityId($student['id']);
                $this->repository->ownedStudent($user, $id);
                $students[] = ['id' => $id->value];
            }
            $accounts = [];
            foreach ($data['accounts'] as $row) {
                $account = $this->accounts->account(new AccountId($row['id']));
                if (
                    $account->studentId()->value !== $row['student_id']
                    || $account->termId()->value !== $row['term_id']
                    || $account->balance()->currency !== $row['currency']
                ) {
                    throw new AccessDeniedException();
                }
                $this->repository->ownedStudent($user, $account->studentId());
                $accounts[] = [
                    'id' => $row['id'], 'student_id' => $row['student_id'], 'term_id' => $row['term_id'],
                    'currency' => $account->balance()->currency, 'balance_minor' => $account->balance()->minor,
                ];
            }
            foreach ($students as $student) {
                $this->repository->ownedStudent($user, new EntityId($student['id']));
            }
            foreach ($accounts as $account) {
                $this->repository->requireOwnedAccount($user, new EntityId($account['id']));
            }
            if (
                $this->repository->personForUser($user)->value !== $person->value
                || $this->access->authenticatedUserId()->value !== $user->value
            ) {
                throw new AccessDeniedException();
            }
            return ['students' => $students, 'accounts' => $accounts, 'payment_id' => EntityId::generate()->value];
        });
    }

    public function statement(AccountId $id): array
    {
        $user = $this->access->authenticatedUserId();
        return $this->transactions->run(function () use ($user, $id): array {
            $accountId = new EntityId((string) $id);
            $this->repository->requireOwnedAccount($user, $accountId);
            $account = $this->accounts->account($id);
            $result = [
                "id" => (string) $id,
                "currency" => $account->balance()->currency,
                "balance_minor" => $account->balance()->minor,
                "entries" => array_map(self::statementEntry(...), $account->entries()),
            ];
            $this->repository->requireOwnedAccount($user, $accountId);
            $this->repository->ownedStudent($user, $account->studentId());
            if ($this->access->authenticatedUserId()->value !== $user->value) {
                throw new AccessDeniedException();
            }
            return $result;
        });
    }

    /** @return array<string, mixed> */
    private static function statementEntry(array $entry): array
    {
        $result = array_intersect_key($entry, array_flip([
            'operation_id', 'type', 'minor', 'currency', 'reversed',
            'charge_source_label', 'registration_price', 'refund_allocations',
        ]));
        if (isset($result['registration_price'])) {
            $result['registration_price'] = array_intersect_key($result['registration_price'], array_flip([
                'name', 'credits_milli', 'rate_minor', 'currency', 'rounding',
            ]));
        }
        if (isset($result['refund_allocations'])) {
            $result['refund_allocations'] = array_map(
                static fn(array $link): array => array_intersect_key($link, array_flip([
                    'payment_operation_id', 'amount_minor',
                ])),
                $result['refund_allocations'],
            );
        }
        return $result;
    }

    public function requestTranscript(
        EntityId $request,
        EntityId $student,
        string $delivery,
        string $recipient,
    ): void {
        $user = $this->access->authenticatedUserId();
        $this->repository->ownedStudent($user, $student);
        if (
            !in_array($delivery, ["pickup", "electronic"], true) ||
            ($delivery === "electronic" &&
                (strlen($recipient) > 191 || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false))
        ) {
            throw new ValidationException([
                ["field" => "recipient", "message" => "Choose pickup or enter a valid recipient email."],
            ]);
        }
        $this->transactions->run(function () use ($request, $student, $user, $delivery, $recipient): void {
            // Serialize retries and never turn a repeated click into duplicate requests.
            $person = $this->repository->personForUser($user);
            $this->repository->lockPerson($person);
            try {
                $existing = $this->repository->transcriptRequest($request);
            } catch (RecordNotFoundException) {
                $existing = null;
            }
            if ($existing !== null) {
                if (
                    $existing["owner_user_id"] !== $user->value ||
                    $existing["student_id"] !== $student->value ||
                    $existing["delivery"] !== $delivery ||
                    $this->cipher->open($existing["encrypted_recipient"]) !==
                        ($delivery === "electronic" ? $recipient : "")
                ) {
                    throw new DomainException("This request identifier has already been used.");
                }
                return;
            }
            $feeTarget = ['student_id' => $student->value];
            $fee = $this->fees->apply('transcript', $person, $user, $feeTarget, $request, $user);
            $this->repository->addTranscriptRequest($request, [
                "student_id" => $student->value,
                "fee_id" => $fee["fee_id"] ?? null,
                "owner_user_id" => $user->value,
                "delivery" => $delivery,
                "encrypted_recipient" => $this->cipher->seal($delivery === "electronic" ? $recipient : ""),
                "status" => "pending",
                "requested_at" => $this->clock->now()->format("Y-m-d\TH:i:sP"),
                "version" => 0,
            ]);
            $this->audit->record($user, "transcript.requested", $request);
            $this->repository->ownedStudent($user, $student);
            if ($this->access->authenticatedUserId()->value !== $user->value) {
                throw new AccessDeniedException();
            }
            $this->fees->assertApplied($fee, 'transcript', $person, $user, $feeTarget, $request);
        });
    }

    /** @return list<array<string, mixed>> */
    public function transcriptQueue(?EntityId $after = null): array
    {
        $this->access->requirePermission("sis:transcript:manage");
        return $this->repository->transcriptRequests(null, $after);
    }

    /** @return array<string, mixed> */
    public function transcriptRequest(EntityId $id): array
    {
        $user = $this->access->authenticatedUserId();
        $record = $this->repository->transcriptRequest($id);
        if ($record["owner_user_id"] !== $user->value) {
            $this->access->requirePermission("sis:transcript:manage");
        }
        $this->fees->verifyTranscript($record);
        $record["recipient"] = $this->cipher->open($record["encrypted_recipient"]);
        unset($record["encrypted_recipient"]);
        return $record;
    }

    public function transitionTranscript(EntityId $id, string $status, int $version): void
    {
        $this->transactions->run(function () use ($id, $status, $version): void {
            $actor = $this->access->authenticatedUserId();
            $record = $this->repository->transcriptRequest($id);
            if ($status === "cancelled") {
                if ($record["owner_user_id"] !== $actor->value) {
                    throw new AccessDeniedException("Access denied.");
                }
                if ($record["status"] !== "pending") {
                    throw new DomainException("Only pending requests can be cancelled.");
                }
            } else {
                $this->access->requirePermission("sis:transcript:manage");
                throw new DomainException(
                    "Prepare a protected document and record delivery evidence through transcript fulfillment.",
                );
            }
            if ((int) $record["version"] !== $version) {
                throw new ConcurrentModificationException("Reload the current transcript request.");
            }
            $this->repository->changeTranscriptStatus($id, $status, $version);
            $this->audit->record($actor, "transcript." . $status, $id);
        });
    }
}
