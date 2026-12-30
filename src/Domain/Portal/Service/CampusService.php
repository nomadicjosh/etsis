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
use Domain\Transcript\ValueObject\MailingAddress;
use Domain\Transfer\Service\TransferService;
use DomainException;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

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
        private \Domain\Transcript\Service\TranscriptOwnerHolds $transcriptHolds,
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
    public function publicData(?EntityId $includeTerm = null): array
    {
        return [
            "terms" => $this->repository->terms($includeTerm),
            "programs" => $this->repository->programs(),
            "news" => $this->repository->news(null),
        ];
    }

    /** @return array{items: list<array<string, mixed>>, next_after: ?string} */
    public function searchTerms(string $code, ?EntityId $after = null): array
    {
        if (mb_strlen($code) > 22 || trim($code) === '' || preg_match('/[\x00-\x1f\x7f]/', $code)) {
            throw new InvalidArgumentException('Invalid academic term search.');
        }
        $items = $this->repository->searchTerms(trim($code), $after);
        return ['items' => array_slice($items, 0, 20), 'next_after' => isset($items[20]) ? $items[19]['id'] : null];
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

    public function campusNews(?EntityId $after = null, ?EntityId $expectedPerson = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->repository->personForUser($actor);
        $items = array_map(
            static fn(array $row): array => [
                'id' => $row['id'],
                'code' => $row['code'],
                'title' => $row['title'],
                'excerpt' => $row['excerpt'],
            ],
            $this->repository->news($actor, $after),
        );
        $this->verifyPortalOwner($actor, $person->value, $expectedPerson);
        return [
            'person_id' => $person->value,
            'items' => $items,
            'next_after' => count($items) === 24 ? $items[23]['id'] : null,
        ];
    }

    public function campusArticle(string $code, ?EntityId $expectedPerson = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->repository->personForUser($actor);
        $article = $this->article($code, true);
        $this->verifyPortalOwner($actor, $person->value, $expectedPerson);
        $content = $article['content_format'] === 'html' ? 'content_html' : 'content';
        return [
            'person_id' => $person->value,
            'id' => $article['id'],
            'code' => $article['code'],
            'title' => $article['title'],
            'content_format' => $article['content_format'],
            $content => $article[$content],
        ];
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
        $context = $this->profileContext();
        $context['contact'] = ['preferred_name' => $context['contact']['preferred_name']];
        return $context;
    }

    /** @return array{person_id: string, items: list<array<string, mixed>>, next_after: ?string} */
    public function applications(
        ?EntityId $expectedPerson = null,
        ?EntityId $after = null,
        ?EntityId $application = null,
    ): array {
        if ($after !== null && $application !== null) {
            throw new \InvalidArgumentException('Choose an application or a page boundary.');
        }
        $actor = $this->access->authenticatedUserId();
        $context = $this->repository->applications($actor, $after, $application);
        $this->verifyPortalOwner($actor, $context['person_id'], $expectedPerson);
        return $context;
    }

    /** @return array{person_id:string,contact:array{preferred_name:string,phone:string,address:string,version:int,mailing_managed:bool}} */
    public function currentContact(EntityId $person): array
    {
        return ["person_id" => $person->value, "contact" => $this->contacts->view($person)];
    }

    public function saveContact(
        string $preferredName,
        string $phone,
        string $address,
        int $version,
        ?EntityId $expectedPerson = null,
    ): void {
        $this->contacts->save($preferredName, $phone, $address, $version, $expectedPerson);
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
    public function reviewDrop(EntityId $student, EntityId $section, EntityId $enrollment): array
    {
        $this->repository->ownedStudent($this->access->authenticatedUserId(), $student);
        return $this->registration->reviewDrop($student, $section, $enrollment);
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
    public function gradebookOverview(
        EntityId $student,
        EntityId $section,
        ?EntityId $enrollment = null,
    ): array {
        return $this->readCoursework($section, $student, $enrollment);
    }

    /** Current working scores for the signed-in learner, not final grade or credit evidence. */
    public function sectionCoursework(EntityId $section, ?EntityId $enrollment = null): array
    {
        return $this->readCoursework($section, null, $enrollment);
    }

    private function readCoursework(EntityId $section, ?EntityId $student, ?EntityId $enrollment): array
    {
        $actor = $this->access->authenticatedUserId();
        return $this->transactions->run(function () use ($actor, $section, $student, $enrollment): array {
            if ($student !== null) {
                $this->repository->ownedStudent($actor, $student);
            }
            $scope = $this->repository->ownedCourseworkSection($actor, $section);
            if ($student !== null && $scope['student_id'] !== $student->value) {
                throw new AccessDeniedException();
            }
            if ($enrollment !== null && $scope['enrollment_id'] !== $enrollment->value) {
                throw new ConcurrentModificationException(\Codefy\Framework\Helpers\trans(
                    'Your registration changed. Refresh your registration list.'
                ));
            }
            try {
                $result = $this->grades->scoreOverview(
                    new EntityId($scope['student_id']),
                    $section,
                    new EntityId($scope['enrollment_id']),
                );
            } catch (DomainException | RecordNotFoundException) {
                throw new AccessDeniedException();
            }
            if ($student !== null) {
                $this->repository->ownedStudent($actor, $student);
            }
            if (
                $scope !== $this->repository->ownedCourseworkSection($actor, $section) ||
                $this->access->authenticatedUserId()->value !== $actor->value
            ) {
                throw new AccessDeniedException();
            }
            return [
                'section_id' => $section->value,
                ...($student === null ? [
                    'section_code' => $scope['section_code'],
                    'course_code' => $scope['course_code'],
                ] : ['student_id' => $student->value]),
                ...($student === null || $enrollment !== null ? ['enrollment_id' => $scope['enrollment_id']] : []),
                ...$this->studentScores($result),
            ];
        });
    }

    /** @return array{items:list<array<string,mixed>>,summary:array<string,mixed>} */
    private function studentScores(array $result): array
    {
        $fields = array_flip([
            'title', 'earned_hundredths', 'possible_hundredths', 'bonus_hundredths', 'excused', 'drop_protected',
            'weight_hundredths', 'excluded', 'dropped', 'category_title', 'category_weight_hundredths',
            'category_drop_lowest',
        ]);
        $score = static fn(array $row): array => array_intersect_key($row, $fields);
        $summary = array_intersect_key($result['summary'], array_flip([
            'mode', 'percent_hundredths', 'coverage_hundredths', 'pending', 'graded', 'excused', 'excluded', 'dropped',
            'bonus_enabled', 'bonus_earned_hundredths', 'bonus_only', 'bonus_pending', 'unapplied_bonus_hundredths',
            'awaiting_categories', 'grade_policy', 'dropped_assignments', 'excused_assignments', 'categories',
        ]));
        foreach (['excused_assignments', 'dropped_assignments'] as $key) {
            if (isset($summary[$key])) {
                $summary[$key] = array_map($score, $summary[$key]);
            }
        }
        if (isset($summary['categories'])) {
            $categoryFields = array_flip([
                'title', 'weight_hundredths', 'assignments', 'graded', 'coverage_hundredths', 'percent_hundredths',
                'drop_lowest', 'dropped', 'excused', 'fully_excused', 'protected_assignments', 'cap_at_hundred',
                'capped', 'raw_percent_hundredths', 'unapplied_bonus_hundredths', 'bonus_only_cap_hundredths',
                'bonus_only_raw_percent_hundredths', 'bonus_only_applied_percent_hundredths', 'bonus_only_limited',
                'regular_bonus_cap_hundredths', 'regular_bonus_raw_percent_hundredths',
                'regular_bonus_applied_percent_hundredths', 'regular_bonus_limited',
            ]);
            $summary['categories'] = array_map(
                static fn(array $row): array => array_intersect_key($row, $categoryFields),
                $summary['categories'],
            );
        }
        return ['items' => array_map($score, $result['items']), 'summary' => $summary];
    }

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
            'linked_refund_minor', 'balance_forward',
        ]));
        // Students see only that a balance was brought forward: never the source system, row or verifier.
        if (($result['balance_forward'] ?? false) !== true) {
            unset($result['balance_forward']);
        }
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

    /** @return array{students: list<array{id: string}>} */
    public function studentLinks(?EntityId $expectedPerson = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->repository->personForUser($actor);
        $students = $this->repository->studentLinks($person);
        $this->verifyPortalOwner($actor, $person->value, $expectedPerson);
        return ['students' => $students];
    }

    private function verifyPortalOwner(EntityId $actor, string $person, ?EntityId $expectedPerson = null): void
    {
        if (
            ($expectedPerson !== null && $person !== $expectedPerson->value)
            || $this->access->authenticatedUserId()->value !== $actor->value
            || $this->repository->personForUser($actor)->value !== $person
        ) {
            throw new AccessDeniedException();
        }
    }

    public function registrationContext(?EntityId $expectedPerson = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->repository->personForUser($actor);
        $students = $this->repository->registrationStudents($person);
        $this->verifyPortalOwner($actor, $person->value, $expectedPerson);
        return ['person' => ['id' => $person->value], 'students' => $students];
    }

    public function registeredSections(
        EntityId $person,
        ?EntityId $student = null,
        ?EntityId $after = null,
        ?EntityId $enrollment = null,
    ): array {
        $actor = $this->access->authenticatedUserId();
        $this->verifyPortalOwner($actor, $person->value);
        if (($student === null) === ($enrollment === null) || ($after !== null && $enrollment !== null)) {
            throw new InvalidArgumentException('Choose a registration page or a specific enrollment.');
        }
        if ($enrollment !== null) {
            $student = $this->repository->registrationStudent($person, $enrollment);
        }
        $page = ['enrollments' => [], 'next_after' => null];
        if ($student !== null) {
            $this->repository->ownedStudent($actor, $student);
            $page = $this->repository->registeredSections($student, $after, $enrollment);
            $this->repository->ownedStudent($actor, $student);
            if ($enrollment !== null && $page['enrollments'] === []) {
                $student = null;
            }
        }
        $this->verifyPortalOwner($actor, $person->value);
        return [
            'person_id' => $person->value,
            'student_id' => $student?->value,
            'after' => $after?->value,
            'enrollment_id' => $enrollment?->value,
            ...$page,
        ];
    }

    public function courseworkChoices(EntityId $person, EntityId $student, ?EntityId $after = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $this->verifyPortalOwner($actor, $person->value);
        $this->repository->ownedStudent($actor, $student);
        $choices = $this->repository->courseworkChoices($student, $after);
        $this->repository->ownedStudent($actor, $student);
        $this->verifyPortalOwner($actor, $person->value);
        return [
            'person_id' => $person->value,
            'student_id' => $student->value,
            'after' => $after?->value,
            ...$choices,
        ];
    }

    public function gradeContext(?EntityId $expectedPerson = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $context = $this->repository->gradeContext($actor);
        $this->verifyPortalOwner($actor, $context['person_id'], $expectedPerson);
        return $context;
    }

    public function profileContext(?EntityId $expectedPerson = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $context = $this->repository->profileContext($actor);
        $person = new EntityId($context['person']['id']);
        $context['contact'] = $this->contacts->view($person);
        $this->verifyPortalOwner($actor, $person->value, $expectedPerson);
        return $context;
    }

    public function transcriptContext(?EntityId $expectedPerson = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $context = $this->repository->transcriptContext($actor);
        $person = new EntityId($context['person']['id']);
        if ($expectedPerson !== null && $person->value !== $expectedPerson->value) {
            throw new AccessDeniedException();
        }
        $requests = $this->ownerTranscriptPage($actor, $person);
        return $context + [
            'transcript_requests' => $requests['items'],
            'transcript_next_after' => $requests['next_after'],
            'request_id' => EntityId::generate()->value,
        ];
    }

    public function ownerTranscripts(?EntityId $after = null): array
    {
        $user = $this->access->authenticatedUserId();
        return $this->ownerTranscriptPage($user, $this->repository->personForUser($user), $after);
    }

    private function ownerTranscriptPage(EntityId $user, EntityId $person, ?EntityId $after = null): array
    {
        $items = $this->repository->transcriptRequests($user, $after, 51);
        $this->verifyPortalOwner($user, $person->value);
        return [
            'person_id' => $person->value,
            'after' => $after?->value,
            'items' => $this->transcriptHolds->annotate(array_slice($items, 0, 50)),
            'next_after' => count($items) > 50 ? $items[49]['id'] : null,
        ];
    }

    private function matchesTranscriptRequest(
        array $record,
        EntityId $actor,
        EntityId $student,
        string $delivery,
        #[\SensitiveParameter] string $recipient,
    ): bool {
        return (
            $record['owner_user_id'] === $actor->value &&
            $record['student_id'] === $student->value &&
            $record['delivery'] === $delivery &&
            in_array($delivery, ['pickup', 'mail', 'electronic'], true) &&
            $this->cipher->open($record['encrypted_recipient']) === $this->sealedRecipient($delivery, $recipient)
        );
    }

    /**
     * The recipient text a request stores: nothing for pickup, the canonical mailing address for mail, and the email
     * of an earlier electronic request, kept only so its original intent can still be confirmed.
     */
    private function sealedRecipient(string $delivery, #[\SensitiveParameter] string $recipient): ?string
    {
        return match ($delivery) {
            'pickup' => '',
            'mail' => (static function () use ($recipient): ?string {
                try {
                    return MailingAddress::fromJson($recipient)->toJson();
                } catch (ValidationException) {
                    return null;
                }
            })(),
            'electronic' => $recipient,
            default => null,
        };
    }

    /** Check the original intent independently of the latest fifty requests and today's fee policy. */
    public function transcriptReceipt(
        EntityId $request,
        EntityId $student,
        string $delivery,
        #[\SensitiveParameter] string $recipient,
    ): ?array {
        $user = $this->access->authenticatedUserId();
        return $this->transactions->run(function () use ($request, $student, $user, $delivery, $recipient): ?array {
            $this->repository->lockTranscriptStudent($student);
            $person = $this->repository->personForUser($user);
            $this->repository->lockPerson($person);
            $this->repository->ownedStudent($user, $student);
            try {
                $record = $this->repository->transcriptRequest($request);
            } catch (RecordNotFoundException) {
                return null;
            }
            if (!$this->matchesTranscriptRequest($record, $user, $student, $delivery, $recipient)) {
                return null;
            }
            $this->fees->verifyTranscript($record);
            $this->verifyPortalOwner($user, $person->value);
            $this->repository->ownedStudent($user, $student);
            return ['request_id' => $request->value, 'student_id' => $student->value, 'delivery' => $delivery];
        });
    }

    public function requestTranscript(
        EntityId $request,
        EntityId $student,
        string $delivery,
        #[\SensitiveParameter] string $recipient,
    ): void {
        $user = $this->access->authenticatedUserId();
        $this->repository->ownedStudent($user, $student);
        // Official transcripts are printed and either picked up sealed or mailed. Electronic delivery is not offered.
        if (!in_array($delivery, ["pickup", "mail"], true)) {
            throw new ValidationException([
                ["field" => "delivery", "message" => trans("Choose pickup or mail.")],
            ]);
        }
        $sealed = $delivery === "mail" ? MailingAddress::fromJson($recipient)->toJson() : "";
        $this->transactions->run(function () use ($request, $student, $user, $delivery, $recipient, $sealed): void {
            // Serialize retries and never turn a repeated click into duplicate requests.
            $this->repository->lockTranscriptStudent($student);
            $person = $this->repository->personForUser($user);
            $this->repository->lockPerson($person);
            $this->repository->ownedStudent($user, $student);
            $this->verifyPortalOwner($user, $person->value);
            try {
                $existing = $this->repository->transcriptRequest($request);
            } catch (RecordNotFoundException) {
                $existing = null;
            }
            if ($existing !== null) {
                if (!$this->matchesTranscriptRequest($existing, $user, $student, $delivery, $recipient)) {
                    throw new DomainException("This request identifier has already been used.");
                }
                $this->fees->verifyTranscript($existing);
                $this->verifyPortalOwner($user, $person->value);
                return;
            }
            $feeTarget = ['student_id' => $student->value];
            $fee = $this->fees->apply('transcript', $person, $user, $feeTarget, $request, $user);
            $record = [
                "student_id" => $student->value,
                "fee_id" => $fee["fee_id"] ?? null,
                "owner_user_id" => $user->value,
                "delivery" => $delivery,
                "encrypted_recipient" => $this->cipher->seal($sealed),
                "status" => "pending",
                "requested_at" => $this->clock->now()->format("Y-m-d\TH:i:sP"),
                "version" => 0,
            ];
            $this->repository->addTranscriptRequest($request, $record);
            $this->audit->record($user, "transcript.requested", $request);
            $this->repository->ownedStudent($user, $student);
            $this->fees->assertApplied($fee, 'transcript', $person, $user, $feeTarget, $request);
            $this->verifyPortalOwner($user, $person->value);
            $this->verifyTranscriptRequestRecord($request, $record);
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
        } else {
            $this->repository->ownedStudent($user, new EntityId($record['student_id']));
        }
        $this->fees->verifyTranscript($record);
        if ($this->access->authenticatedUserId()->value !== $user->value) {
            throw new AccessDeniedException();
        }
        $recipient = $this->cipher->open($record["encrypted_recipient"]);
        unset($record["encrypted_recipient"]);
        if ($record["delivery"] === "mail") {
            // Staff print the whole address on the envelope; the owner sees it as they entered it.
            $record["recipient"] = "";
            $record["mailing_address"] = MailingAddress::fromJson($recipient)->toArray();
        } else {
            $record["recipient"] = $recipient;
        }
        return $this->transcriptHolds->annotate([$record])[0];
    }

    public function transitionTranscript(EntityId $id, string $status, int $version): void
    {
        $this->transactions->run(function () use ($id, $status, $version): void {
            $actor = $this->access->authenticatedUserId();
            $record = $this->repository->transcriptRequest($id);
            if ($status !== "cancelled") {
                $this->access->requirePermission("sis:transcript:manage");
                throw new DomainException(
                    "Prepare a protected document and record delivery evidence through transcript fulfillment.",
                );
            }
            if ($record["owner_user_id"] !== $actor->value) {
                throw new AccessDeniedException("Access denied.");
            }
            $student = new EntityId($record['student_id']);
            $this->repository->lockTranscriptStudent($student);
            $person = $this->repository->personForUser($actor);
            $this->repository->lockPerson($person);
            $this->repository->ownedStudent($actor, $student);
            $this->verifyPortalOwner($actor, $person->value);
            $this->verifyTranscriptRequestRecord($id, $record);
            if ($record["status"] !== "pending") {
                throw new DomainException("Only pending requests can be cancelled.");
            }
            if ((int) $record["version"] !== $version) {
                throw new ConcurrentModificationException("Reload the current transcript request.");
            }
            $this->repository->changeTranscriptStatus($id, $status, $version);
            $this->audit->record($actor, "transcript." . $status, $id);
            $this->repository->ownedStudent($actor, $student);
            $this->fees->verifyTranscript($record);
            $this->verifyPortalOwner($actor, $person->value);
            $this->verifyTranscriptRequestRecord($id, array_replace($record, [
                'status' => $status,
                'version' => $version + 1,
            ]));
        });
    }

    private function verifyTranscriptRequestRecord(EntityId $id, #[\SensitiveParameter] array $expected): void
    {
        $saved = $this->repository->transcriptRequest($id);
        if (
            !array_all($expected, static fn(mixed $value, string $key): bool =>
                array_key_exists($key, $saved)
                && ($key === 'version' ? (int) $saved[$key] === (int) $value : $saved[$key] === $value))
        ) {
            throw new ConcurrentModificationException(trans('The transcript request changed. Review it again.'));
        }
    }
}
