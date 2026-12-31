<?php

declare(strict_types=1);

namespace Domain\Registration\Waitlist;

use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Catalog\Course;
use Domain\Registration\RegistrationWindow;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Registration\Section;
use Domain\Registration\Service\RegistrationWindowService;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Service\StudentActivityLedger;
use Domain\Student\Service\StudentPrimaryProgramLedger;

final readonly class WaitlistService
{
    public const string DUTY = "sis:registration:waitlist";
    public function __construct(
        private WaitlistLedger $ledger,
        private WaitlistRepository $records,
        private RegistrationRepository $registration,
        private AdmissionsRepository $admissions,
        private StudentAccess $access,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proofs,
        private RegistrationWindowService $windows,
        private StudentActivityLedger $activity,
        private StudentPrimaryProgramLedger $programs,
        private HistoricalEventEvidence $evidence,
        private WaitlistOfferService $offers,
        private WaitlistPriorityFacts $priority,
        private WaitlistOfferWindowService $offerWindows,
    ) {
    }
    public function policy(EntityId $section): array
    {
        return $this->policyState($section)[0];
    }
    /** @return array{0:array<string, mixed>,1:SectionWaitlist} The policy view and the root it was read from. */
    private function policyState(EntityId $section): array
    {
        $actor = $this->policyAuthority();
        $offering = $this->registration->section($section);
        $root = $this->ledger->load($section, WaitlistLedger::budget());
        $labels = $this->programLabels($root->policy());
        $window = $this->offerWindowView($root, $offering->termId);
        $this->policyAuthority($actor);
        return [[
            "policy" => $root->policy(),
            "version" => $root->playhead(),
            "waiting_count" => count($root->active()),
            ...($labels === [] ? [] : ["program_labels" => $labels]),
            ...$this->lotteryView($root),
            ...$window,
        ], $root];
    }
    /** Refuse a policy change that would leave too little history to resolve every waiting request. */
    private function reserveFits(SectionWaitlist $root): void
    {
        if (!$root->policyChangeFits()) {
            throw new ValidationException([
                [
                    "field" => "policy",
                    "message" =>
                        "The rest of this waitlist's history is reserved for resolving its waiting requests. " .
                        "Change the policy after some requests are registered, withdrawn or expired.",
                ],
            ]);
        }
    }
    public function reviewPolicy(
        EntityId $section,
        array $policy,
        int $version,
        #[\SensitiveParameter] string $reason,
    ): array {
        $actor = $this->policyAuthority();
        $reason = $this->reason($reason);
        $policy = WaitlistPolicy::from($policy)->describe();
        [$current, $root] = $this->policyState($section);
        if ($current["version"] !== $version) {
            throw new ConcurrentModificationException(
                "The waitlist changed. Review its policy again.",
            );
        }
        $this->orderingChange($current["policy"], $policy, $current["waiting_count"]);
        if ($version >= 1900) {
            throw new ValidationException([
                [
                    "field" => "policy",
                    "message" =>
                        "The waitlist policy history reached its bounded allowance. " .
                        "Existing places retain resolution capacity.",
                ],
            ]);
        }
        $this->reserveFits($root);
        $operation = EntityId::generate();
        $intent = SectionWaitlist::intent(
            ["operation_id" => $operation->value, "policy" => $policy],
            $reason,
        );
        $this->policyAuthority($actor);
        return [
            "operation_id" => $operation->value,
            "policy" => $policy,
            "version" => $version,
            "reason" => $reason,
            "waiting_count" => $current["waiting_count"],
            "review_token" => $this->proofs->issue(
                "waitlist",
                "policy",
                $section,
                $actor,
                $operation,
                WaitlistPolicy::hash([$intent, $version]),
            ),
        ];
    }
    public function confirmPolicy(
        EntityId $section,
        EntityId $operation,
        array $policy,
        int $version,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $token,
    ): array {
        $actor = $this->policyAuthority();
        [$reason, $payload, $intent] = $this->policyInstruction($operation, $policy, $reason);
        return $this->transactions->run(function () use (
            $section,
            $operation,
            $version,
            $reason,
            $token,
            $actor,
            $payload,
            $intent,
        ): array {
            $this->roles->lock();
            $this->registration->lockSection($section);
            $budget = WaitlistLedger::budget();
            $root = $this->ledger->load($section, $budget);
            $accepted = $root->receipt($operation);
            $revision = WaitlistPolicy::hash([$intent, $version]);
            if ($accepted !== null) {
                return $this->acceptedPolicy($section, $operation, $actor, $revision, $intent, $token, $accepted);
            }
            $this->proofs->validate(
                $token,
                "waitlist",
                "policy",
                $section,
                $actor,
                $operation,
                $revision,
                false,
            );
            if ($root->playhead() !== $version || $version >= 1900) {
                throw new ConcurrentModificationException(
                    "The waitlist changed. Review its policy again.",
                );
            }
            $this->reserveFits($root);
            $this->orderingChange($root->policy(), $payload["policy"], count($root->active()));
            $this->audit->record($actor, "waitlist.policy_set", $section);
            $this->policyAuthority($actor);
            $this->proofs->validate(
                $token,
                "waitlist",
                "policy",
                $section,
                $actor,
                $operation,
                $revision,
            );
            if ($this->ledger->load($section, $budget)->playhead() !== $version) {
                throw new ConcurrentModificationException(
                    "The waitlist changed before its policy was accepted.",
                );
            }
            $this->ledger->append(
                $section,
                $root,
                $payload,
                true,
                new EventContext($actor, $this->clock->now(), $operation, reason: $reason),
            );
            $this->policyAuthority($actor);
            $this->proofs->validate(
                $token,
                "waitlist",
                "policy",
                $section,
                $actor,
                $operation,
                $revision,
            );
            return $this->verifiedResult($operation, $root->receipt($operation));
        });
    }
    /**
     * The result of the waitlist policy this actor already recorded under the reviewed proof. It repeats
     * confirmPolicy's authority, lock, proof and receipt checks and records nothing.
     *
     * @return array<string,mixed>
     */
    public function policyConfirmation(
        EntityId $section,
        EntityId $operation,
        array $policy,
        int $version,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $token,
    ): array {
        $actor = $this->policyAuthority();
        [, , $intent] = $this->policyInstruction($operation, $policy, $reason);
        return $this->transactions->run(function () use (
            $section,
            $operation,
            $version,
            $token,
            $actor,
            $intent,
        ): array {
            $this->roles->lock();
            $this->registration->lockSection($section);
            $accepted = $this->ledger->load($section, WaitlistLedger::budget())->receipt($operation)
                ?? throw new RecordNotFoundException(
                    \Codefy\Framework\Helpers\trans("This waitlist policy was not recorded. Review it again."),
                );
            $revision = WaitlistPolicy::hash([$intent, $version]);
            return $this->acceptedPolicy($section, $operation, $actor, $revision, $intent, $token, $accepted);
        });
    }

    /**
     * Ordering decides every waiting request's place, so it changes only while none waits. A new lottery
     * must draw in the future, so every request it orders is accepted under the reviewed policy.
     */
    private function orderingChange(array $current, array $proposed, int $waiting): void
    {
        if (WaitlistPolicy::orderingOf($current) === WaitlistPolicy::orderingOf($proposed)) {
            return;
        }
        if ($waiting > 0) {
            throw new ValidationException([
                [
                    "field" => "ordering",
                    "message" =>
                        "Priority groups, lottery and ordering can change only while no requests are waiting. " .
                        "Other policy choices can still change.",
                ],
            ]);
        }
        $drawAt = $proposed["lottery_draw_at"] ?? null;
        if (
            $drawAt !== null &&
            $drawAt <= $this->clock->now()->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z')
        ) {
            throw new ValidationException([
                [
                    "field" => "lottery_draw_at",
                    "message" => "Choose a lottery draw time in the future.",
                ],
            ]);
        }
    }

    /** Current labels for the programs a ranked policy names; display only, never part of a decision. */
    private function programLabels(array $policy): array
    {
        $programs = [];
        foreach ($policy["priority_groups"] ?? [] as $group) {
            array_push($programs, ...($group["program_ids"] ?? []));
        }
        return $programs === [] ? [] : $this->priority->programLabels($programs);
    }

    /**
     * The window an offer issued now would receive under a timed-offer policy, and its source: this section's
     * hours, or the term's published step (or that the term has none, so no offers are issued). Display only;
     * the offer decision rereads it under the section lock.
     */
    private function offerWindowView(SectionWaitlist $root, EntityId $term): array
    {
        $policy = WaitlistPolicy::from($root->policy());
        if (!$policy->timedOffers()) {
            return [];
        }
        try {
            $closes = $this->registration->window($term)->dates->end
                ?->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z');
        } catch (RecordNotFoundException) {
            $closes = null;
        }
        $view = ["timezone" => $this->clock->now()->getTimezone()->getName()]
        + ($closes === null ? [] : ["registration_closes_at" => $closes]);
        if (!$policy->termWindow()) {
            return ["offer_window" => ["source" => "section", "offer_hours" => $policy->offerHours] + $view];
        }
        $published = $this->offerWindows->current($term);
        if ($published === null) {
            return ["offer_window" => ["source" => "term", "published" => false] + $view];
        }
        $step = TermOfferWindows::stepAt($published["definition"], $this->clock->now());
        return ["offer_window" => [
            "source" => "term",
            "published" => true,
            "publication_id" => $published["publication_id"],
            "version" => $published["version"],
            "steps" => $published["definition"]["steps"],
            "step" => $step["step"],
            "offer_hours" => $step["offer_hours"],
        ] + $view];
    }

    /** The lottery state of a ranked lottery policy; absent otherwise. */
    private function lotteryView(SectionWaitlist $root): array
    {
        $drawAt = $root->policy()["lottery_draw_at"] ?? null;
        return $drawAt === null ? [] : ["lottery" => [
            "draw_at" => $drawAt,
            "drawn" => $root->lotteryDrawn(),
            "timezone" => $this->clock->now()->getTimezone()->getName(),
        ]];
    }

    /** A request's own recorded priority group under a ranked policy, without its facts. */
    private function priorityView(SectionWaitlist $root, ?string $entry): array
    {
        $placement = $entry === null ? null : $root->placement($entry);
        if ($placement === null) {
            return [];
        }
        $groups = $root->policy()["priority_groups"] ?? [];
        return ["priority_group" => [
            "rank" => $placement["group"],
            "of" => count($groups) + 1,
            "label" => $groups[$placement["group"] - 1]["label"] ?? null,
        ]];
    }

    /** @return array{0: string, 1: array<string,mixed>, 2: string} reason, payload and intent */
    private function policyInstruction(EntityId $operation, array $policy, #[\SensitiveParameter] string $reason): array
    {
        $reason = $this->reason($reason);
        $policy = WaitlistPolicy::from($policy)->describe();
        $payload = ["operation_id" => $operation->value, "policy" => $policy];
        return [$reason, $payload, SectionWaitlist::intent($payload, $reason)];
    }

    /** The replay of an accepted policy decision: the same proof, actor and intent, or nothing. */
    private function acceptedPolicy(
        EntityId $section,
        EntityId $operation,
        EntityId $actor,
        string $revision,
        string $intent,
        #[\SensitiveParameter] string $token,
        array $accepted,
    ): array {
        $this->proofs->validate($token, "waitlist", "policy", $section, $actor, $operation, $revision, true);
        $this->sameReceipt($accepted, $actor, $intent);
        $this->policyAuthority($actor);
        return $this->verifiedResult($operation, $accepted);
    }

    public function policyReceipt(EntityId $section, EntityId $operation): array
    {
        $actor = $this->policyAuthority();
        return $this->transactions->run(function () use ($section, $operation, $actor): array {
            $this->roles->lock();
            $this->registration->lockSection($section);
            $this->registration->section($section);
            $this->policyAuthority($actor);
            $receipt = $this->ledger->load($section, WaitlistLedger::budget())->receipt($operation);
            if (
                $receipt === null || $receipt["action"] !== "policy" || $receipt["actor_id"] !== $actor->value
            ) {
                throw new RecordNotFoundException(
                    \Codefy\Framework\Helpers\trans("Saved waitlist policy decision not found.")
                );
            }
            $this->audit->record($actor, "waitlist.policy_receipt_read", $section);
            $this->policyAuthority($actor);
            if ($this->ledger->load($section, WaitlistLedger::budget())->receipt($operation) !== $receipt) {
                throw new CorruptHistoryException();
            }
            return $this->verifiedResult($operation, $receipt) + [
                "section_id" => $section->value,
                "policy" => $receipt["policy"],
                "recorded_at" => $receipt["recorded_at"],
            ];
        });
    }

    public function view(EntityId $student, EntityId $section, bool $staff): array
    {
        $actor = $this->authorize($student, $staff);
        $learner = $this->admissions->student($student);
        $root = $this->ledger->load($section, WaitlistLedger::budget());
        $s = $this->registration->section($section);
        $course = $this->registration->courseForSection($s);
        try {
            $window = $this->windows->checked($s->termId, $this->registration->window($s->termId));
            $sectionAccess = $this->sectionAccess($s, $course, $window, $staff);
        } catch (
            CorruptHistoryException | RecordNotFoundException | ConcurrentModificationException
            | \InvalidArgumentException | \DateMalformedStringException
        ) {
            $sectionAccess = 'unverified';
        }
        $mine = $root->forStudent($student->value);
        if ($mine !== null && $mine['person_id'] !== $learner->personId->value) {
            throw new ConcurrentModificationException(
                \Codefy\Framework\Helpers\trans(
                    'The waiting request belongs to a different person. Review its routing.'
                )
            );
        }
        try {
            $this->activity->verify($learner);
            $this->programs->verify($learner);
            $enrollment = $this->registration->enrollment($student, $section);
            $studentAccess = match (true) {
                !$learner->active => 'inactive',
                $enrollment === null => 'open',
                $enrollment->status->isEnrolled() => 'enrolled',
                default => 'prior_enrollment',
            };
        } catch (
            CorruptHistoryException | RecordNotFoundException | ConcurrentModificationException
            | HistoryReadLimitException
        ) {
            $studentAccess = 'unverified';
        }
        $rank =
        $mine === null
        ? null
        : array_search($mine["id"], array_column($root->active(), "id"), true) + 1;
        $this->authorize($student, $staff, $actor);
        if ($this->admissions->student($student) != $learner) {
            throw new ConcurrentModificationException(
                \Codefy\Framework\Helpers\trans('The student context changed. Refresh waitlist options.')
            );
        }
        return [
            "student_id" => $student->value,
            "section_id" => $section->value,
            "section_code" => $s->code,
            "course_code" => $course->code,
            "policy" => $root->policy(),
            "waiting_count" => count($root->active()),
            "entry_id" => $mine["id"] ?? null,
            "rank" => $rank,
            ...($mine === null ? [] : $this->offerView($root, $mine["id"])),
            ...$this->heldView($root, $mine["id"] ?? null),
            "next_in_line" => ($root->firstInLine()["id"] ?? null) === ($mine["id"] ?? null),
            ...$this->priorityView($root, $mine["id"] ?? null),
            ...$this->lotteryView($root),
            'section_access' => $sectionAccess,
            'student_access' => $studentAccess,
            ...(!$root->requestFits() ? [
                "request_history_limit_reached" => true,
            ] : []),
            ...(isset($mine["student_credit_choice"]) ? [
                "credits_milli" => $mine["student_credit_choice"]["credits_milli"],
            ] : []),
            ...(!$s->studentSelectableCredits ? [] : [
                'student_selectable_credits' => true,
                'credit_policy' => $course->creditPolicy?->describe(),
                'credits_milli' => $mine === null ? $course->registrationCreditsMilli()
                    : ($mine['student_credit_choice']['credits_milli'] ?? null),
            ]),
            "seats_remaining" => max(0, $s->capacity - $this->registration->sectionCount($section)),
        ];
    }

    private function sectionAccess(Section $section, Course $course, RegistrationWindow $window, bool $staff): string
    {
        return match (true) {
            !$section->active || !$course->active => 'inactive',
            !$staff && !$section->webRegistration => 'staff_only',
            !$staff && !$window->isOpen($this->clock->now()) => 'window_closed',
            default => 'open',
        };
    }

    public function listing(EntityId $section, int $after = 0): array
    {
        $actor = $this->staff();
        if ($after < 0) {
            throw new ValidationException([
                ["field" => "after", "message" => "Use a valid queue position."],
            ]);
        }
        return $this->transactions->run(function () use ($section, $after, $actor): array {
            $this->audit->record($actor, "waitlist.queue_read", $section);
            $this->staff($actor);
            $page = $this->queuePage($section, $after);
            $this->staff($actor);
            return $page;
        });
    }

    private function queuePage(EntityId $section, int $after): array
    {
        $s = $this->registration->section($section);
        $root = $this->ledger->load($section, WaitlistLedger::budget());
        $active = $root->active();
        // Ranked order is not accepted order, so a ranked queue pages by place instead of accepted position.
        $ranked = WaitlistPolicy::from($root->policy())->ranked();
        $rows = $ranked ? array_slice($active, min($after, count($active))) : array_values(
            array_filter($active, static fn(array $e): bool => $e["position"] > $after),
        );
        $items = [];
        $entryIds = array_column($active, "id");
        foreach (array_slice($rows, 0, 21) as $index => $entry) {
            $person = $this->admissions->person(new EntityId($entry["person_id"]));
            $student = $this->admissions->student(new EntityId($entry["student_id"]));
            if ($student->personId->value !== $person->id->value) {
                throw new CorruptHistoryException();
            }
            if ($index === 20) {
                break;
            }
            $items[] = [
                "entry_id" => $entry["id"],
                "student_id" => $entry["student_id"],
                "current_name" => $person->givenName . " " . $person->familyName,
                "current_institutional_id" => $person->institutionalId->value,
                "accepted_position" => $entry["position"],
                ...(isset($entry["student_credit_choice"]) ? [
                    "credits_milli" => $entry["student_credit_choice"]["credits_milli"],
                ] : []),
                "rank" => array_search($entry["id"], $entryIds, true) + 1,
                ...$this->offerView($root, $entry["id"]),
                ...$this->priorityView($root, $entry["id"]),
            ];
        }
        return [
            "section_id" => $section->value,
            "section_code" => $s->code,
            "policy" => $root->policy(),
            "after" => $after,
            "active_before_page" => count($active) - count($rows),
            "waiting_count" => count($active),
            "seats_remaining" => max(0, $s->capacity - $this->registration->sectionCount($section)),
            "items" => $items,
            ...$this->heldView($root, null),
            ...$this->lotteryView($root),
            "next_after" => count($rows) > 20 ? ($ranked ? $after + 20 : $items[19]["accepted_position"]) : null,
        ];
    }
    public function mine(EntityId $student, ?EntityId $after = null): array
    {
        $actor = $this->authorize($student, false);
        $person = $this->admissions->student($student)->personId;
        $rows = $this->records->mine($student, $after);
        $budget = WaitlistLedger::budget();
        $sections = [];
        $items = [];
        foreach ($rows as $row) {
            $section = new EntityId($row["section_id"]);
            $root = $sections[$section->value] ??= $this->ledger->load($section, $budget);
            $items[] = $this->ownerEntry($row, $student, $person, $section, $root);
        }
        $this->recheckOwner($student, $person, $actor);
        return ["student_id" => $student->value, "after" => $after?->value,
            "items" => array_slice($items, 0, 10), "next_after" => count($rows) > 10 ? $rows[9]["id"] : null];
    }

    public function ownerRequest(EntityId $student, EntityId $id): array
    {
        $actor = $this->authorize($student, false);
        $person = $this->admissions->student($student)->personId;
        $row = $this->records->ownedEntry($id, $student, $person) ?? throw new RecordNotFoundException();
        $section = new EntityId($row["section_id"]);
        $root = $this->ledger->load($section, WaitlistLedger::budget());
        $item = $this->ownerEntry($row, $student, $person, $section, $root);
        $entry = $root->entries()[$id->value];
        $details = $item + [
            "student_id" => $student->value,
            "status_at" => $entry["changed_at"],
        ];
        if ($item["status"] === "registered") {
            $details["enrollment_id"] = $entry["enrollment_id"];
        }
        $this->recheckOwner($student, $person, $actor);
        return $details;
    }

    /** @return array<string,mixed> */
    public function requestReceipt(
        EntityId $student,
        EntityId $section,
        EntityId $operation,
        bool $staff
    ): array {
        $actor = $this->receiptActor($student, $staff);
        $person = $this->admissions->student($student)->personId;
        $root = $this->ledger->load($section, WaitlistLedger::budget());
        $saved = $root->receipt($operation);
        if (
            $saved === null || $saved["actor_id"] !== $actor->value
            || !in_array($saved["action"], ["requested", "cancelled"], true)
        ) {
            throw new RecordNotFoundException();
        }
        $entry = $root->entries()[$saved["entry_id"]] ?? throw new CorruptHistoryException();
        if ($entry["student_id"] !== $student->value || $entry["person_id"] !== $person->value) {
            throw new RecordNotFoundException();
        }
        $this->receiptActor($student, $staff, $actor, $person);
        return $this->verifiedResult($operation, $saved);
    }

    /** @return array<string,mixed> */
    public function requestReceiptByReference(EntityId $student, EntityId $operation, bool $staff): array
    {
        $actor = $this->receiptActor($student, $staff);
        $person = $this->admissions->student($student)->personId;
        $events = $this->evidence->operationEvents($operation);
        $stored = count($events ?? []) === 1 ? $events[0] : null;
        if (
            $stored === null || !$stored->event instanceof WaitlistPlaceWasChanged
            || $stored->context->actor?->value !== $actor->value
        ) {
            throw new RecordNotFoundException();
        }
        $facts = $stored->event->payload();
        if (
            $facts["operation_id"] !== $operation->value
            || $facts["student_id"] !== $student->value || $facts["person_id"] !== $person->value
            || !in_array($facts["action"], ["requested", "cancelled"], true)
        ) {
            throw new RecordNotFoundException();
        }
        $section = new EntityId((string) $stored->event->aggregateId());
        $saved = $this->requestReceipt($student, $section, $operation, $staff);
        $this->receiptActor($student, $staff, $actor, $person);
        return $saved + ["section_id" => $section->value, "student_id" => $student->value];
    }

    /** @return array<string,mixed> */
    public function staffRemovalReceipt(EntityId $section, EntityId $operation): array
    {
        $actor = $this->staff();
        $saved = $this->ledger->load($section, WaitlistLedger::budget())->receipt($operation);
        if ($saved === null || $saved["actor_id"] !== $actor->value || $saved["action"] !== "removed") {
            throw new RecordNotFoundException();
        }
        $this->staff($actor);
        return $this->verifiedResult($operation, $saved);
    }

    private function receiptActor(
        EntityId $student,
        bool $staff,
        ?EntityId $expected = null,
        ?EntityId $person = null
    ): EntityId {
        $actor = $this->authorize($student, $staff, $expected);
        if (
            ($staff && $this->access->requirePermission('sis:student:read')->value !== $actor->value)
            || ($person !== null && $this->admissions->student($student)->personId->value !== $person->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function recheckOwner(EntityId $student, EntityId $person, EntityId $actor): void
    {
        if ($this->admissions->student($student)->personId->value !== $person->value) {
            throw new AccessDeniedException();
        }
        $this->authorize($student, false, $actor);
    }

    private function ownerEntry(
        array $row,
        EntityId $student,
        EntityId $person,
        EntityId $section,
        SectionWaitlist $root,
    ): array {
        $entry = $this->ledger->verifyIndexedEntry($row, $root);
        if ($entry['student_id'] !== $student->value || $entry['person_id'] !== $person->value) {
            throw new CorruptHistoryException();
        }
        $s = $this->registration->section($section);
        $course = $this->registration->courseForSection($s);
        return [
            "entry_id" => $entry["id"],
            "section_id" => $section->value,
            "section_code" => $s->code,
            "course_code" => $course->code,
            "status" => $entry["status"],
            "requested_at" => $root->requestedAt($entry["id"]),
            ...(isset($entry["student_credit_choice"]) ? [
                "credits_milli" => $entry["student_credit_choice"]["credits_milli"],
            ] : []),
            "rank" => $entry["status"] === "active"
                ? array_search($entry["id"], array_column($root->active(), "id"), true) + 1
                : null,
            ...$this->offerView($root, $entry["id"]),
            // A waiting request shows its section's lottery draw time, as the owner's waitlist view already does.
            ...($entry["status"] === "active" ? $this->lotteryView($root) : []),
        ];
    }
    public function review(
        EntityId $student,
        EntityId $section,
        string $action,
        bool $staff,
        ?EntityId $expectedEntry,
        #[\SensitiveParameter] ?string $reason = null,
        ?int $creditsMilli = null,
    ): array {
        $actor = $this->authorize($student, $staff);
        $this->action($action, $staff);
        $reason =
        $action === "removed" ? $this->reason($reason ?? "") : $this->standardReason($action);
        return $this->transactions->run(function () use (
            $student,
            $section,
            $action,
            $staff,
            $expectedEntry,
            $reason,
            $actor,
            $creditsMilli,
        ): array {
            $this->lock($student, $section);
            $this->authorize($student, $staff, $actor);
            $budget = WaitlistLedger::budget();
            $root = $this->ledger->load($section, $budget);
            if (
                ($action === "requested") !== ($expectedEntry === null) ||
                ($expectedEntry !== null &&
                    ($root->forStudent($student->value)["id"] ?? null) !== $expectedEntry->value)
            ) {
                throw new ConcurrentModificationException(
                    "The selected waitlist request changed. Refresh it.",
                );
            }
            $operation = EntityId::generate();
            [$payload, $revision] = $this->change(
                $student,
                $section,
                $action,
                $operation,
                $root,
                $staff,
                $reason,
                $budget,
                $creditsMilli,
            );
            $this->authorize($student, $staff, $actor);
            return [
                "operation_id" => $operation->value,
                "entry_id" => $payload["entry_id"],
                "revision" => $revision,
                "action" => $action,
                "reason" => $reason,
                ...(isset($payload["student_credit_choice"]) ? [
                    "credits_milli" => $payload["student_credit_choice"]["credits_milli"],
                ] : []),
                "review_token" => $this->proofs->issue(
                    "waitlist",
                    $staff ? "staff" : "owner",
                    $section,
                    $actor,
                    $operation,
                    $revision,
                ),
            ];
        });
    }
    public function confirm(
        EntityId $student,
        EntityId $section,
        EntityId $operation,
        string $action,
        bool $staff,
        string $revision,
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] ?string $reason = null,
        ?int $creditsMilli = null,
    ): array {
        $actor = $this->authorize($student, $staff);
        $this->action($action, $staff);
        $reason =
        $action === "removed" ? $this->reason($reason ?? "") : $this->standardReason($action);
        return $this->transactions->run(function () use (
            $student,
            $section,
            $operation,
            $action,
            $staff,
            $revision,
            $token,
            $reason,
            $actor,
            $creditsMilli,
        ): array {
            $this->lock($student, $section);
            $this->authorize($student, $staff, $actor);
            $budget = WaitlistLedger::budget();
            $root = $this->ledger->load($section, $budget);
            $accepted = $root->receipt($operation);
            if ($accepted !== null) {
                return $this->acceptedChange(
                    $student,
                    $section,
                    $operation,
                    $action,
                    $staff,
                    $revision,
                    $token,
                    $reason,
                    $creditsMilli,
                    $actor,
                    $root,
                    $accepted,
                );
            }
            $this->proofs->validate(
                $token,
                "waitlist",
                $staff ? "staff" : "owner",
                $section,
                $actor,
                $operation,
                $revision,
                false,
            );
            [$payload, $current] = $this->change(
                $student,
                $section,
                $action,
                $operation,
                $root,
                $staff,
                $reason,
                $budget,
                $creditsMilli,
            );
            if (!hash_equals($revision, $current)) {
                throw new ConcurrentModificationException(
                    "The waitlist request or section policy changed. Review again.",
                );
            }
            $this->audit->record($actor, "waitlist." . $action, new EntityId($payload["entry_id"]));
            $this->authorize($student, $staff, $actor);
            $this->proofs->validate(
                $token,
                "waitlist",
                $staff ? "staff" : "owner",
                $section,
                $actor,
                $operation,
                $revision,
            );
            $fresh = $this->ledger->load($section, $budget);
            [, $current] = $this->change(
                $student,
                $section,
                $action,
                $operation,
                $fresh,
                $staff,
                $reason,
                $budget,
                $creditsMilli,
            );
            if (!hash_equals($revision, $current)) {
                throw new ConcurrentModificationException(
                    "The waitlist source changed before completion. Review again.",
                );
            }
            $this->ledger->append(
                $section,
                $fresh,
                $payload,
                false,
                new EventContext($actor, $this->clock->now(), $operation, reason: $reason),
            );
            if ($action !== "requested" && $this->offersApply($fresh)) {
                // A declined offer or closed request passes its seat on in the same transaction.
                $this->offers->refresh($section);
            }
            $this->authorize($student, $staff, $actor);
            $this->proofs->validate(
                $token,
                "waitlist",
                $staff ? "staff" : "owner",
                $section,
                $actor,
                $operation,
                $revision,
            );
            return $this->verifiedResult($operation, $fresh->receipt($operation));
        });
    }
    /**
     * The result of the waitlist change this actor already recorded under the reviewed proof. It repeats
     * confirm's authorization, locks, proof and receipt checks and records nothing.
     *
     * @return array<string,mixed>
     */
    public function confirmation(
        EntityId $student,
        EntityId $section,
        EntityId $operation,
        string $action,
        bool $staff,
        string $revision,
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] ?string $reason = null,
        ?int $creditsMilli = null,
    ): array {
        $actor = $this->authorize($student, $staff);
        $this->action($action, $staff);
        $reason =
        $action === "removed" ? $this->reason($reason ?? "") : $this->standardReason($action);
        return $this->transactions->run(function () use (
            $student,
            $section,
            $operation,
            $action,
            $staff,
            $revision,
            $token,
            $reason,
            $actor,
            $creditsMilli,
        ): array {
            $this->lock($student, $section);
            $this->authorize($student, $staff, $actor);
            $root = $this->ledger->load($section, WaitlistLedger::budget());
            $accepted = $root->receipt($operation) ?? throw new RecordNotFoundException(
                \Codefy\Framework\Helpers\trans("This waitlist change was not recorded. Review it again."),
            );
            return $this->acceptedChange(
                $student,
                $section,
                $operation,
                $action,
                $staff,
                $revision,
                $token,
                $reason,
                $creditsMilli,
                $actor,
                $root,
                $accepted,
            );
        });
    }

    /** The replay of an accepted waitlist change: the same proof, actor, entry and intent, or nothing. */
    private function acceptedChange(
        EntityId $student,
        EntityId $section,
        EntityId $operation,
        string $action,
        bool $staff,
        string $revision,
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] string $reason,
        ?int $creditsMilli,
        EntityId $actor,
        SectionWaitlist $root,
        array $accepted,
    ): array {
        $this->proofs->validate(
            $token,
            "waitlist",
            $staff ? "staff" : "owner",
            $section,
            $actor,
            $operation,
            $revision,
            true,
        );
        $entry =
        $root->entries()[$accepted["entry_id"]] ?? throw new CorruptHistoryException();
        $payload = [
            "operation_id" => $operation->value,
            "action" => $action,
            "entry_id" => $entry["id"],
            "student_id" => $student->value,
            "person_id" => $this->admissions->student($student)->personId->value,
            "policy_position" => $entry["policy_position"],
            "enrollment_id" => null,
        ];
        if ($action === 'requested' && isset($entry['student_credit_choice'])) {
            $choice = \Domain\Registration\ValueObject\SelectedRegistrationCredits::from(
                $entry['student_credit_choice']
            );
            \Domain\Registration\ValueObject\SelectedRegistrationCredits::retry($choice, $creditsMilli);
            $payload['student_credit_choice'] = $choice->values();
        } elseif ($action === 'requested' && $creditsMilli !== null) {
            throw new ConcurrentModificationException(\Codefy\Framework\Helpers\trans(
                'The accepted waitlist request has no student credit choice.'
            ));
        }
        $placement = $action === 'requested' ? $root->placement($entry['id']) : null;
        if ($placement !== null) {
            $payload['priority'] = ['group' => $placement['group'], 'facts' => $placement['facts']];
        }
        $this->sameReceipt($accepted, $actor, SectionWaitlist::intent($payload, $reason));
        $this->authorize($student, $staff, $actor);
        return $this->verifiedResult($operation, $accepted);
    }

    private function change(
        EntityId $student,
        EntityId $section,
        string $action,
        EntityId $operation,
        SectionWaitlist $root,
        bool $staff,
        string $reason,
        HistoryReadBudget $budget,
        ?int $creditsMilli = null,
    ): array {
        $s = $this->admissions->student($student);
        $entry = $root->forStudent($student->value);
        $setup = null;
        $choice = null;
        if ($action === "requested") {
            $this->activity->verify($s);
            $this->programs->verify($s);
            $offering = $this->registration->section($section);
            $this->registration->lockCourse($offering->courseId);
            $course = $this->registration->courseForSection($offering);
            if (!$offering->studentSelectableCredits && $creditsMilli !== null) {
                throw new ValidationException([['field' => 'credits_milli', 'message' =>
                    \Codefy\Framework\Helpers\trans(
                        'This section uses one fixed offering quantity. Refresh its credit information.'
                    )]]);
            }
            $choice = \Domain\Registration\ValueObject\SelectedRegistrationCredits::choose(
                $offering,
                $course,
                $creditsMilli
            );
            if ($choice !== null) {
                $this->ledger->verifyCreditChoice($choice, $offering, $course, $budget);
            }
            $window = $this->windows->checked(
                $offering->termId,
                $this->registration->window($offering->termId),
            );
            if (
                !$root->policy()["enabled"] ||
                count($root->active()) >= $root->policy()["maximum_active"] ||
                !$root->requestFits() ||
                $entry !== null ||
                !$s->active ||
                $this->sectionAccess($offering, $course, $window, $staff) !== 'open' ||
                $this->registration->enrollment($student, $section) !== null ||
                ($root->active() === [] &&
                    $this->registration->sectionCount($section) < $offering->capacity)
            ) {
                throw new ValidationException([
                    [
                        "field" => "waitlist",
                        "message" =>
                            "Waitlisting is unavailable, already requested, or a seat is available " .
                            "for ordinary registration. Closed enrollments need registrar review.",
                    ],
                ]);
            }
            $entry = [
                "id" => $operation->value,
                "student_id" => $student->value,
                "person_id" => $s->personId->value,
                "policy_position" => $root->policyPosition(),
            ];
            $setup = [
                $root->policyPosition(),
                $offering->termId->value,
                $offering->courseId->value,
                $offering->webRegistration,
                $offering->active,
                $course->active,
                $window->fingerprint(),
            ];
        }
        if ($entry === null || $entry["person_id"] !== $s->personId->value) {
            throw new ConcurrentModificationException(
                "The active waitlist request changed. Refresh it.",
            );
        }
        $payload = [
            "operation_id" => $operation->value,
            "action" => $action,
            "entry_id" => $entry["id"],
            "student_id" => $student->value,
            "person_id" => $s->personId->value,
            "policy_position" => $entry["policy_position"],
            "enrollment_id" => null,
        ];
        if ($choice !== null) {
            $payload["student_credit_choice"] = $choice->values();
        }
        if ($action === "requested") {
            $policy = WaitlistPolicy::from($root->policy());
            if ($policy->ranked()) {
                // Decided once, from facts read now, and recorded; later changes never move the request.
                $facts = $this->priority->assess(
                    $student,
                    $this->registration->section($section)->courseId,
                    $policy->facts(),
                );
                if (!$policy->validFacts($facts)) {
                    throw new CorruptHistoryException();
                }
                $payload["priority"] = ["group" => $policy->place($facts), "facts" => $facts];
            }
        }
        return [
            $payload,
            WaitlistPolicy::hash([$section->value, $payload, $setup, $staff, $reason]),
        ];
    }
    private function offersApply(SectionWaitlist $root): bool
    {
        return $root->offers() !== [] || WaitlistPolicy::from($root->policy())->timedOffers();
    }
    /** The read-only offer view at this instant; a passed deadline shows as no longer holding the seat. */
    private function offerView(SectionWaitlist $root, string $entry): array
    {
        $offer = $root->offerFor($entry);
        return $offer === null ? [] : ["offer" => [
            "expires_at" => $offer["expires_at"],
            "open" => $root->offerOpen($entry, $this->clock->now()),
            "timezone" => $this->clock->now()->getTimezone()->getName(),
        ]];
    }
    /** Seats held by other open offers, shown only when any are held. */
    private function heldView(SectionWaitlist $root, ?string $entry): array
    {
        $held = $root->heldForOthers($entry, $this->clock->now());
        return $held === 0 ? [] : ["seats_held" => $held];
    }
    private function lock(EntityId $student, EntityId $section): void
    {
        // Student requests share the access state; a role change takes it exclusively and waits for them.
        $this->roles->share();
        $this->registration->lockStudent($student);
        $this->registration->lockPerson($this->admissions->student($student)->personId);
        $this->registration->lockSection($section);
    }
    private function authorize(EntityId $student, bool $staff, ?EntityId $expected = null): EntityId
    {
        $actor = $staff ? $this->staff() : $this->access->authenticatedUserId();
        $s = $this->admissions->student($student);
        if (
            !$staff &&
            $this->admissions->person($s->personId)->ownerUserId?->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        if ($expected !== null && $actor->value !== $expected->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }
    private function staff(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission(self::DUTY);
        if (
            $this->access->requirePermission("sis:registration:manage")->value !== $actor->value ||
            ($expected !== null && $expected->value !== $actor->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }
    private function policyAuthority(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission("sis:registration:policy");
        if (
            $this->access->requirePermission("sis:registration:manage")->value !== $actor->value ||
            ($expected !== null && $expected->value !== $actor->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }
    private function action(string $action, bool $staff): void
    {
        if (!in_array($action, ["requested", "cancelled", ...$staff ? ["removed"] : []], true)) {
            throw new ValidationException([
                [
                    "field" => "action",
                    "message" => "Choose join, withdraw or an authorized removal.",
                ],
            ]);
        }
    }
    private function reason(#[\SensitiveParameter] string $reason): string
    {
        if (
            !mb_check_encoding($reason, "UTF-8") ||
            trim($reason) === "" ||
            mb_strlen($reason) > 1000 ||
            preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $reason)
        ) {
            throw new ValidationException([
                [
                    "field" => "reason",
                    "message" => "Provide a reason of up to one thousand characters.",
                ],
            ]);
        }
        return trim($reason);
    }
    private function standardReason(string $action): string
    {
        return $action === "requested"
        ? "An authorized caller requested a place on this section waitlist."
        : "An authorized caller withdrew this section waitlist request.";
    }
    private function sameReceipt(array $accepted, EntityId $actor, string $intent): void
    {
        if ($accepted["actor_id"] !== $actor->value || !hash_equals($accepted["intent"], $intent)) {
            throw new AccessDeniedException();
        }
    }
    private function verifiedResult(EntityId $operation, array $accepted): array
    {
        $this->ledger->verifyOperation($operation);
        return [
            "status" => "recorded",
            "operation_id" => $operation->value,
            "entry_id" => $accepted["entry_id"],
            "action" => $accepted["action"],
            "accepted_position" => $accepted["version"],
        ];
    }
}
