<?php

declare(strict_types=1);

namespace Domain\Registration\Waitlist;

use Domain\Audit\Repository\AuditTrail;
use Domain\Registration\Enrollment;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

/**
 * Every registration path uses this boundary, including direct, grouped and schedule registrations. An open
 * seat offer holds one seat for its request; any other open seat follows accepted order among requests
 * without an offer, and is open to anyone once no such request waits.
 */
final readonly class WaitlistSeatGuard
{
    public function __construct(
        private WaitlistLedger $ledger,
        private AuditTrail $audit,
        private Clock $clock,
        private \Domain\Shared\Security\StudentAccess $access,
        private \Domain\Shared\Service\ReviewProof $proofs,
        private RegistrationRepository $registration,
    ) {
    }
    public function status(
        EntityId $section,
        EntityId $student,
        ?HistoryReadBudget $budget = null,
    ): array {
        return $this->statuses($section, [$student], $budget)[$student->value];
    }

    /** One verified section read for a bounded registration group. */
    public function statuses(
        EntityId $section,
        array $students,
        ?HistoryReadBudget $budget = null,
        bool $coordinated = false,
    ): array {
        $root = $this->ledger->load($section, $budget ?? WaitlistLedger::budget());
        $active = $root->active();
        $now = $this->clock->now();
        $unheld = $this->unheldSeats($section, $root, $now);
        $line = $root->firstInLine();
        $pending = $active !== [] && $root->lotteryPending();
        $selected = array_fill_keys(array_map(static fn(EntityId $id): string => $id->value, $students), true);
        $predecessors = [];
        $included = true;
        foreach ($active as $entry) {
            if ($root->offerFor($entry['id']) !== null) {
                continue;
            }
            $predecessors[$entry['student_id']] = $included;
            $included = $included && isset($selected[$entry['student_id']]);
        }
        $results = [];
        foreach ($students as $student) {
            $mine = $root->forStudent($student->value);
            $index =
            $mine === null
            ? false
            : array_search($mine["id"], array_column($active, "id"), true);
            $inOrder = $coordinated && ($predecessors[$student->value] ?? $included);
            $offer = $mine === null ? null : $root->offerFor($mine["id"]);
            $fifo = $line === null || $line["student_id"] === $student->value || $inOrder;
            $results[$student->value] = [
                "enabled" => $root->policy()["enabled"],
                "waiting_count" => count($active),
                "can_register" => !$pending && ($offer !== null
                    ? $root->offerOpen($mine["id"], $now)
                    : $fifo && $unheld),
                "entry_id" => $mine["id"] ?? null,
                "rank" => $index === false ? null : $index + 1,
                ...($offer === null ? [] : [
                    "offer" => [
                        "expires_at" => $offer["expires_at"],
                        "open" => $root->offerOpen($mine["id"], $now),
                    ],
                ]),
                ...(isset($mine["student_credit_choice"]) ? [
                    "credits_milli" => $mine["student_credit_choice"]["credits_milli"],
                ] : []),
            ] + (!$coordinated || $active === [] ? [] : [
                'queue_version' => $root->playhead(),
                'selected_predecessors' => $line !== null && $inOrder
                    && $line['student_id'] !== $student->value,
            ]);
        }
        return $results;
    }

    /** Internal completion boundary; the coordinator holds the section lock and owns the transaction. */
    public function verifyVersion(EntityId $section, int $expected, HistoryReadBudget $budget): void
    {
        if ($this->ledger->load($section, $budget)->playhead() !== $expected) {
            throw new ConcurrentModificationException(
                \Codefy\Framework\Helpers\trans('The coordinated waitlist changed before completion. Review again.'),
            );
        }
    }
    public function claim(
        EntityId $section,
        EntityId $student,
        EntityId $person,
        ?WaitlistBypass $bypass = null,
        ?HistoryReadBudget $budget = null,
        ?WaitlistBatchRead $batch = null,
    ): WaitlistClaim {
        $budget ??= WaitlistLedger::budget();
        $root = $batch === null
        ? $this->ledger->load($section, $budget)
        : $this->ledger->batchRead($section, $budget, $batch);
        $mine = $root->forStudent($student->value);
        if ($mine !== null && $mine['person_id'] !== $person->value) {
            throw new ConcurrentModificationException(
                \Codefy\Framework\Helpers\trans(
                    'The waiting request belongs to a different person. Review its routing.',
                ),
            );
        }
        $first = $root->firstInLine();
        $now = $this->clock->now();
        $offered = $mine !== null && $root->offerFor($mine["id"]) !== null;
        if ($root->active() !== [] && $root->lotteryPending()) {
            throw new ValidationException([
                [
                    "field" => "waitlist",
                    "message" =>
                        "This section's waitlist lottery has not been drawn. " .
                        "Seats are allocated in lottery order after the draw.",
                ],
            ]);
        }
        if ($bypass !== null) {
            $this->bypassAuthority($bypass);
            $this->bypassEntry($root, $section, $student, $bypass);
        } elseif ($offered && !$root->offerOpen($mine["id"], $now)) {
            throw new ValidationException([
                [
                    "field" => "waitlist",
                    "message" => "This waitlist seat offer has expired. The seat passes to the next request.",
                ],
            ]);
        } elseif (!$offered && !$this->unheldSeats($section, $root, $now)) {
            throw new ValidationException([
                [
                    "field" => "waitlist",
                    "message" =>
                        "Every open seat is held for a waitlist request with an active seat offer. " .
                        "Try again after those offers are accepted, declined or expired.",
                ],
            ]);
        } elseif (!$offered && $first !== null && $first["student_id"] !== $student->value) {
            throw new ValidationException([
                [
                    "field" => "waitlist",
                    "message" =>
                        "Earlier accepted waitlist requests have priority. " .
                        "Register the oldest request first or obtain a reviewed removal.",
                ],
            ]);
        }
        return new WaitlistClaim(
            $section,
            $student,
            $root->playhead(),
            $bypass?->entry->value ?? ($offered ? $mine["id"] : $first["id"] ?? null),
            $budget,
            $bypass,
            $mine["student_credit_choice"]["credits_milli"] ?? null,
            $batch,
        );
    }
    public function complete(WaitlistClaim $claim, Enrollment $enrollment, EntityId $actor): void
    {
        if (
            $claim->student->value !== $enrollment->studentId->value ||
            $claim->section->value !== $enrollment->sectionId->value
        ) {
            throw new ConcurrentModificationException("The seat-priority scope changed.");
        }
        $root = $claim->batch === null
        ? $this->ledger->load($claim->section, $claim->budget)
        : $this->ledger->batchRead($claim->section, $claim->budget, $claim->batch);
        if (
            $root->playhead() !== $claim->version ||
            ($root->active() !== [] && $root->lotteryPending()) ||
            ($claim->bypass === null && ($root->firstInLine()["id"] ?? null) !== $claim->entry &&
                ($claim->entry === null || !$root->offerOpen($claim->entry, $this->clock->now())))
        ) {
            throw new ConcurrentModificationException(
                "The waitlist changed during registration. Review again.",
            );
        }
        if ($claim->entry === null) {
            return;
        }
        $bypass = $claim->bypass;
        if ($bypass !== null) {
            $this->bypassAuthority($bypass, $actor);
            $this->bypassEntry($root, $claim->section, $claim->student, $bypass);
        }
        $entry = $root->entries()[$claim->entry];
        $operation = $bypass?->operation ?? DerivedIdentity::from($enrollment->id, "waitlist.registration");
        $this->ledger->append(
            $claim->section,
            $root,
            [
                "operation_id" => $operation->value,
                "action" => "registered",
                "entry_id" => $entry["id"],
                "student_id" => $entry["student_id"],
                "person_id" => $entry["person_id"],
                "policy_position" => $entry["policy_position"],
                "enrollment_id" => $enrollment->id->value,
            ] + ($bypass === null ? [] : ['priority_bypass' => [
                'review_revision' => $bypass->revision(),
                'queue_version' => $root->playhead(),
                'earlier_entry_ids' => array_column(array_slice(
                    $root->active(),
                    0,
                    array_search($entry['id'], array_column($root->active(), 'id'), true),
                ), 'id'),
            ]]),
            false,
            new EventContext(
                $actor,
                $this->clock->now(),
                $operation,
                causation: $enrollment->id,
                reason: $bypass?->reason ?? match (true) {
                    $root->offerFor($entry["id"]) !== null =>
                        "Timed waitlist seat offer accepted by genuine course registration.",
                    $root->offers() !== [] =>
                        "Oldest accepted waitlist request without a seat offer completed by genuine course " .
                        "registration, using an open seat that no offer holds.",
                    default => "Oldest accepted waitlist request completed by genuine course registration.",
                },
            ),
        );
        if ($claim->batch !== null) {
            $this->ledger->rememberBatchHead($claim->batch, $root);
        }
        $this->audit->record($actor, "registration.waitlist_registered", $enrollment->id);
        $current = $claim->batch === null
        ? $this->ledger->load($claim->section, $claim->budget)
        : $this->ledger->batchRead($claim->section, $claim->budget, $claim->batch);
        if ($current->playhead() !== $root->playhead()) {
            throw new ConcurrentModificationException(
                "The waitlist changed before registration completed.",
            );
        }
    }

    /**
     * Whether an open seat remains beyond those open offers hold. Without open offers, capacity stays with
     * the registration boundary and its own full-section check. The caller holds the section lock.
     */
    private function unheldSeats(EntityId $section, SectionWaitlist $root, \DateTimeImmutable $now): bool
    {
        $held = $root->heldForOthers(null, $now);
        if ($held === 0) {
            return true;
        }
        $offering = $this->registration->section($section);
        return $offering->capacity - $this->registration->sectionCount($section) > $held;
    }

    private function bypassAuthority(WaitlistBypass $bypass, ?EntityId $expected = null): void
    {
        $actor = $this->access->requirePermission(WaitlistBypass::DUTY);
        foreach ([WaitlistService::DUTY, 'sis:registration:manage'] as $duty) {
            if ($this->access->requirePermission($duty)->value !== $actor->value) {
                throw new \Domain\Shared\Exception\AccessDeniedException();
            }
        }
        if ($expected !== null && $actor->value !== $expected->value) {
            throw new \Domain\Shared\Exception\AccessDeniedException();
        }
        $this->proofs->validate(
            $bypass->token,
            'waitlist',
            'priority_bypass',
            $bypass->section,
            $actor,
            $bypass->operation,
            $bypass->revision(),
        );
    }

    private function bypassEntry(
        SectionWaitlist $root,
        EntityId $section,
        EntityId $student,
        WaitlistBypass $bypass,
    ): void {
        $entry = $root->forStudent($student->value);
        if (
            $bypass->section->value !== $section->value || $bypass->student->value !== $student->value ||
            $bypass->version !== $root->playhead() || ($entry['id'] ?? null) !== $bypass->entry->value ||
            ($entry['person_id'] ?? null) !== $bypass->person->value ||
            ($root->active()[0]['id'] ?? null) === $bypass->entry->value
        ) {
            throw new ConcurrentModificationException('The reviewed waitlist bypass changed. Review again.');
        }
    }
}
