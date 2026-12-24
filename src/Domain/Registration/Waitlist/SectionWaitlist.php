<?php

declare(strict_types=1);

namespace Domain\Registration\Waitlist;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Codefy\Domain\EventSourcing\DomainEvent;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\ValueObject\EntityId;

/** Accepted per-section order, without browser-time fairness or inferred earlier requests. */
final class SectionWaitlist extends EventSourcedAggregate
{
    public const int MAX_EVENTS = 2000;
    public const int MAX_REQUEST_EVENT_POSITION = 1800;
    public const array POLICY_FIELDS = ["operation_id", "policy", "intent"];
    public const array PLACE_FIELDS = [
        "operation_id",
        "action",
        "entry_id",
        "student_id",
        "person_id",
        "policy_position",
        "enrollment_id",
        "intent",
    ];
    public const array OFFER_FIELDS = [
        "operation_id",
        "action",
        "entry_id",
        "student_id",
        "person_id",
        "policy_position",
        "expires_at",
        "offer_hours",
        "intent",
    ];
    private array $entries = [];
    /** Open timed seat offers by request; closed offers remain only in protected history. */
    private array $offers = [];
    /** The authenticated effective time of the event being applied; never a browser or replay clock. */
    private ?\DateTimeImmutable $applyingAt = null;
    /** Opening times reconstructed from genuine request events, never part of the routing projection. */
    private array $requestedAt = [];
    private array $receipts = [];
    private array $bypasses = [];
    private array $policy = [
        "enabled" => false,
        "maximum_active" => 50,
        "ordering" => "accepted_fifo",
        "allocation" => "oldest_may_register",
    ];
    private int $policyPosition = 0;
    public static function validate(#[\SensitiveParameter] array $p, bool $policy): void
    {
        try {
            $keys = $policy ? self::POLICY_FIELDS : self::PLACE_FIELDS;
            if (!$policy && array_key_exists('student_credit_choice', $p)) {
                $keys[] = 'student_credit_choice';
                if ($p['action'] !== 'requested' || !is_array($p['student_credit_choice'])) {
                    throw new CorruptHistoryException();
                }
                \Domain\Registration\ValueObject\SelectedRegistrationCredits::from($p['student_credit_choice']);
            }
            if (!$policy && array_key_exists('priority_bypass', $p)) {
                $keys[] = 'priority_bypass';
                $bypass = $p['priority_bypass'];
                if (
                    $p['action'] !== 'registered' || !is_array($bypass) || count($bypass) !== 3 ||
                    !is_string($bypass['review_revision'] ?? null) ||
                    !preg_match('/^[a-f0-9]{64}$/D', $bypass['review_revision']) ||
                    !is_int($bypass['queue_version'] ?? null) || $bypass['queue_version'] < 1 ||
                    $bypass['queue_version'] >= self::MAX_EVENTS ||
                    !is_array($bypass['earlier_entry_ids'] ?? null) ||
                    !array_is_list($bypass['earlier_entry_ids']) ||
                    count($bypass['earlier_entry_ids']) < 1 || count($bypass['earlier_entry_ids']) > 99 ||
                    count(array_unique($bypass['earlier_entry_ids'])) !== count($bypass['earlier_entry_ids'])
                ) {
                    throw new CorruptHistoryException();
                }
                foreach ($bypass['earlier_entry_ids'] as $id) {
                    new EntityId($id);
                }
            }
            if (count($keys) !== count($p) || array_diff(array_keys($p), $keys) !== []) {
                throw new CorruptHistoryException();
            }
            new EntityId($p["operation_id"]);
            if (!is_string($p["intent"]) || !preg_match('/^[a-f0-9]{64}$/D', $p["intent"])) {
                throw new CorruptHistoryException();
            }
            if ($policy) {
                WaitlistPolicy::from($p["policy"]);
                return;
            }
            foreach (["entry_id", "student_id", "person_id"] as $key) {
                new EntityId($p[$key]);
            }
            if (
                !in_array(
                    $p["action"],
                    ["requested", "cancelled", "removed", "registered"],
                    true,
                ) ||
                !is_int($p["policy_position"]) ||
                $p["policy_position"] < 1 ||
                $p["policy_position"] > 1900 ||
                ($p["enrollment_id"] !== null) !== ($p["action"] === "registered")
            ) {
                throw new CorruptHistoryException();
            }
            if ($p["enrollment_id"] !== null) {
                new EntityId($p["enrollment_id"]);
            }
            if ($p["action"] === "requested" && $p["entry_id"] !== $p["operation_id"]) {
                throw new CorruptHistoryException();
            }
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }
    public static function validateOffer(#[\SensitiveParameter] array $p): void
    {
        try {
            if (count($p) !== count(self::OFFER_FIELDS) || array_diff(array_keys($p), self::OFFER_FIELDS) !== []) {
                throw new CorruptHistoryException();
            }
            foreach (["operation_id", "entry_id", "student_id", "person_id"] as $key) {
                new EntityId($p[$key]);
            }
            if (
                !in_array($p["action"], ["offered", "expired"], true) ||
                !is_string($p["intent"]) || !preg_match('/^[a-f0-9]{64}$/D', $p["intent"]) ||
                !is_int($p["policy_position"]) || $p["policy_position"] < 1 || $p["policy_position"] > 1900 ||
                !is_int($p["offer_hours"]) || $p["offer_hours"] < 1 ||
                $p["offer_hours"] > WaitlistPolicy::MAXIMUM_OFFER_HOURS ||
                !is_string($p["expires_at"]) ||
                !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $p["expires_at"]) ||
                \DateTimeImmutable::createFromFormat(
                    '!Y-m-d\TH:i:s\Z',
                    $p["expires_at"],
                    new \DateTimeZone("UTC"),
                )?->format('Y-m-d\TH:i:s\Z') !== $p["expires_at"]
            ) {
                throw new CorruptHistoryException();
            }
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }
    /** The deadline an offer issued at this authenticated time receives under this window. */
    public static function offerDeadline(\DateTimeImmutable $at, int $hours): string
    {
        return $at->setTimezone(new \DateTimeZone("UTC"))
            ->modify("+" . $hours . " hours")
            ->format('Y-m-d\TH:i:s\Z');
    }
    public function accept(#[\SensitiveParameter] StoredEvent $stored): void
    {
        $this->applyAccepted($stored->event, $stored->context);
    }
    /** For a genuine command after append; replay calls the same contract with authenticated stored context. */
    public function applyAccepted(
        #[\SensitiveParameter] DomainEvent $event,
        #[\SensitiveParameter] EventContext $context,
    ): void {
        $policy = $event instanceof WaitlistPolicyWasSet;
        $offer = $event instanceof WaitlistOfferWasChanged;
        if (!$policy && !$offer && !($event instanceof WaitlistPlaceWasChanged)) {
            throw new CorruptHistoryException();
        }
        $p = $event->payload();
        if ($offer) {
            self::validateOffer($p);
        } else {
            self::validate($p, $policy);
        }
        if (
            !$event->aggregateId()->equals($this->aggregateId()) ||
            $event->playhead() !== $this->playhead() + 1 ||
            $event->playhead() > self::MAX_EVENTS ||
            isset($this->receipts[$p["operation_id"]]) ||
            $context->origin !== "command" ||
            $context->actor === null ||
            $context->effectiveAt === null ||
            $context->reason === null ||
            $context->correlation?->value !== $p["operation_id"] ||
            !hash_equals($p["intent"], self::intent($p, $context->reason))
        ) {
            throw new CorruptHistoryException();
        }
        $this->applyingAt = $context->effectiveAt;
        try {
            $this->applyThat($event);
        } finally {
            $this->applyingAt = null;
        }
        $this->playhead = $event->playhead();
        $this->receipts[$p["operation_id"]] = [
            "actor_id" => $context->actor->value,
            "intent" => $p["intent"],
            "version" => $event->playhead(),
            "action" => $policy ? "policy" : $p["action"],
            "entry_id" => $p["entry_id"] ?? null,
        ];
        if ($policy) {
            $this->receipts[$p["operation_id"]] += [
                "policy" => WaitlistPolicy::from($this->policy())->describe(),
                "recorded_at" => $context->effectiveAt->format(DATE_ATOM),
            ];
        }
        if (isset($p['priority_bypass'])) {
            $this->bypasses[] = [
                'operation_id' => $p['operation_id'], 'entry_id' => $p['entry_id'],
                'student_id' => $p['student_id'], 'person_id' => $p['person_id'],
                'enrollment_id' => $p['enrollment_id'], 'accepted_position' => $event->playhead(),
                'earlier_requests' => count($p['priority_bypass']['earlier_entry_ids']),
                'actor_id' => $context->actor->value, 'reason' => $context->reason,
                'effective_at' => $context->effectiveAt->format(DATE_ATOM),
            ];
            $this->receipts[$p['operation_id']] += [
                'bypass_revision' => $p['priority_bypass']['review_revision'],
                'enrollment_id' => $p['enrollment_id'],
                'student_id' => $p['student_id'],
                'person_id' => $p['person_id'],
            ];
        }
        if ($offer) {
            $this->receipts[$p["operation_id"]]["expires_at"] = $p["expires_at"];
        }
        if (!$policy && (!$offer || $p["action"] === "expired")) {
            $changedAt = $context->effectiveAt->format(DATE_ATOM);
            $this->entries[$p["entry_id"]]["changed_at"] = $changedAt;
            if ($p["action"] === "requested") {
                $this->requestedAt[$p["entry_id"]] = $changedAt;
            }
        }
    }
    public static function intent(array $payload, string $reason): string
    {
        unset($payload["intent"]);
        return WaitlistPolicy::hash([$payload, $reason]);
    }
    public function whenWaitlistPolicyWasSet(WaitlistPolicyWasSet $event): void
    {
        $p = $event->payload();
        self::validate($p, true);
        if ($event->playhead() > 1900) {
            throw new CorruptHistoryException();
        }
        $this->policy = $p["policy"];
        $this->policyPosition = $event->playhead();
    }
    public function whenWaitlistPlaceWasChanged(WaitlistPlaceWasChanged $event): void
    {
        $p = $event->payload();
        self::validate($p, false);
        if ($p["action"] === "requested") {
            if (
                !$this->policy["enabled"] ||
                $event->playhead() > self::MAX_REQUEST_EVENT_POSITION ||
                $p["policy_position"] !== $this->policyPosition ||
                isset($this->entries[$p["entry_id"]]) ||
                $this->forStudent($p["student_id"]) !== null ||
                count($this->active()) >= $this->policy["maximum_active"]
            ) {
                throw new CorruptHistoryException();
            }
            $this->entries[$p["entry_id"]] = [
                "id" => $p["entry_id"],
                "student_id" => $p["student_id"],
                "person_id" => $p["person_id"],
                "position" => $event->playhead(),
                "policy_position" => $p["policy_position"],
                "status" => "active",
                "enrollment_id" => null,
            ] + (isset($p["student_credit_choice"]) ? [
                "student_credit_choice" => \Domain\Registration\ValueObject\SelectedRegistrationCredits::from(
                    $p["student_credit_choice"]
                )->values()] : []);
            return;
        }
        $entry = $this->entries[$p["entry_id"]] ?? throw new CorruptHistoryException();
        $earlier = [];
        foreach ($this->active() as $waiting) {
            if ($waiting['id'] === $entry['id']) {
                break;
            }
            $earlier[] = $waiting['id'];
        }
        if (
            isset($p['priority_bypass']) &&
            ($p['priority_bypass']['queue_version'] !== $event->playhead() - 1 ||
            $p['priority_bypass']['earlier_entry_ids'] !== $earlier)
        ) {
            throw new CorruptHistoryException();
        }
        if (
            $entry["status"] !== "active" ||
            $entry["student_id"] !== $p["student_id"] ||
            $entry["person_id"] !== $p["person_id"] ||
            $entry["policy_position"] !== $p["policy_position"] ||
            ($p["action"] === "registered" && !isset($p['priority_bypass']) &&
                ($this->firstInLine()["id"] ?? null) !== $p["entry_id"] &&
                !$this->offerHeld($p["entry_id"])) ||
            ($p["action"] === "registered" && !isset($p['priority_bypass']) &&
                isset($this->offers[$p["entry_id"]]) && !$this->offerHeld($p["entry_id"]))
        ) {
            throw new CorruptHistoryException();
        }
        $this->entries[$p["entry_id"]]["status"] = $p["action"];
        $this->entries[$p["entry_id"]]["enrollment_id"] = $p["enrollment_id"];
        unset($this->offers[$p["entry_id"]]);
    }
    public function whenWaitlistOfferWasChanged(WaitlistOfferWasChanged $event): void
    {
        $p = $event->payload();
        self::validateOffer($p);
        $entry = $this->entries[$p["entry_id"]] ?? throw new CorruptHistoryException();
        // Deadline checks need the recorded effective time, which the ledger supplies; a contextless
        // framework replay still verifies every structural invariant.
        $at = $this->applyingAt;
        if (
            $entry["status"] !== "active" ||
            $entry["student_id"] !== $p["student_id"] ||
            $entry["person_id"] !== $p["person_id"] ||
            $entry["policy_position"] !== $p["policy_position"]
        ) {
            throw new CorruptHistoryException();
        }
        if ($p["action"] === "offered") {
            $policy = WaitlistPolicy::from($this->policy);
            if (
                !$policy->timedOffers() ||
                $policy->offerHours !== $p["offer_hours"] ||
                isset($this->offers[$p["entry_id"]]) ||
                ($at !== null && self::offerDeadline($at, $p["offer_hours"]) !== $p["expires_at"])
            ) {
                throw new CorruptHistoryException();
            }
            $this->offers[$p["entry_id"]] = [
                "expires_at" => $p["expires_at"],
                "offer_hours" => $p["offer_hours"],
                "offered_position" => $event->playhead(),
            ];
            return;
        }
        $open = $this->offers[$p["entry_id"]] ?? throw new CorruptHistoryException();
        if (
            $open["expires_at"] !== $p["expires_at"] ||
            $open["offer_hours"] !== $p["offer_hours"] ||
            ($at !== null && $this->offerOpen($p["entry_id"], $at))
        ) {
            throw new CorruptHistoryException();
        }
        $this->entries[$p["entry_id"]]["status"] = "expired";
        $this->entries[$p["entry_id"]]["enrollment_id"] = null;
        unset($this->offers[$p["entry_id"]]);
    }
    /** Whether the offer held its seat when the event being applied was decided. */
    private function offerHeld(string $entry): bool
    {
        return $this->applyingAt === null
        ? isset($this->offers[$entry])
        : $this->offerOpen($entry, $this->applyingAt);
    }
    /** Open offers by request id: deadline, window and the accepted position that issued them. */
    public function offers(): array
    {
        return $this->offers;
    }
    public function offerFor(string $entry): ?array
    {
        return $this->offers[$entry] ?? null;
    }
    /** Whether a recorded offer still holds its seat at this instant. A passed deadline no longer does. */
    public function offerOpen(string $entry, ?\DateTimeImmutable $at): bool
    {
        $offer = $this->offers[$entry] ?? null;
        return $offer !== null && $at !== null &&
        $at->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z') < $offer["expires_at"];
    }
    /**
     * The earliest active request without a recorded offer. It has priority for open seats no offer holds;
     * without any offers it is simply the oldest active request.
     */
    public function firstInLine(): ?array
    {
        foreach ($this->active() as $entry) {
            if (!isset($this->offers[$entry["id"]])) {
                return $entry;
            }
        }
        return null;
    }
    /** Open, unexpired offers held for requests other than this one. */
    public function heldForOthers(?string $entry, \DateTimeImmutable $at): int
    {
        return count(array_filter(
            array_keys($this->offers),
            fn(string $id): bool => $id !== $entry && $this->offerOpen($id, $at),
        ));
    }
    public function policy(): array
    {
        return $this->policy;
    }
    public function policyPosition(): int
    {
        return $this->policyPosition;
    }
    public function active(): array
    {
        return array_values(
            array_filter($this->entries, static fn(array $e): bool => $e["status"] === "active"),
        );
    }
    public function entries(): array
    {
        return $this->entries;
    }
    public function requestedAt(string $entry): string
    {
        return $this->requestedAt[$entry] ?? throw new CorruptHistoryException();
    }
    /** Restricted workflow evidence; never part of the ordinary queue or owner projection. */
    public function bypasses(): array
    {
        return $this->bypasses;
    }
    public function forStudent(string $student): ?array
    {
        return array_find(
            $this->active(),
            static fn(array $e): bool => $e["student_id"] === $student,
        );
    }
    public function receipt(EntityId $operation): ?array
    {
        return $this->receipts[$operation->value] ?? null;
    }
    public function projection(): array
    {
        return [
            "policy" => $this->policy,
            "policy_position" => $this->policyPosition,
            "active" => array_map(static function (array $e): array {
                unset($e["changed_at"]);
                return $e;
            }, $this->active()),
        ] + ($this->offers === [] ? [] : ["offers" => $this->offers]);
    }
    public function __debugInfo(): array
    {
        return ["waitlist" => "[restricted waitlist history]"];
    }
}
