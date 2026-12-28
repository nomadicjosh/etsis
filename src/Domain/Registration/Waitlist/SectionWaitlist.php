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
    /** Recorded when no lottery draw or offer deadline is pending; it sorts after every real instant. */
    public const string NOTHING_DUE = "9999-12-31T23:59:59Z";
    /** Recorded when a pending draw has no readable time, so the next run looks at the section. */
    public const string DUE_NOW = "0000-01-01T00:00:00Z";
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
    public const array LOTTERY_FIELDS = [
        "operation_id",
        "policy_position",
        "lottery_draw_at",
        "seed",
        "drawn_entry_ids",
        "intent",
    ];
    private array $entries = [];
    /** Recorded priority placement by request under a ranked policy: group and the facts that decided it. */
    private array $placements = [];
    /** The recorded lottery draw for the current ordering, or null while none is recorded. */
    private ?array $lottery = null;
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
            if (!$policy && array_key_exists('priority', $p)) {
                $keys[] = 'priority';
                $priority = $p['priority'];
                if (
                    $p['action'] !== 'requested' || !is_array($priority) || array_is_list($priority)
                    || array_keys($priority) !== ['group', 'facts'] && array_keys($priority) !== ['facts', 'group']
                    || !is_int($priority['group']) || $priority['group'] < 1
                    || $priority['group'] > WaitlistPolicy::MAXIMUM_GROUPS + 1 || !is_array($priority['facts'])
                ) {
                    throw new CorruptHistoryException();
                }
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
            $window = array_key_exists("window", $p);
            if ($window) {
                if (($p["action"] ?? null) !== "offered") {
                    throw new CorruptHistoryException();
                }
                self::validateWindow($p["window"]);
                unset($p["window"]);
            }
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
    /**
     * The recorded source of an offer's window: this section's hours, or a step of the term's published
     * windows; "closes_at" is present only when registration closing capped the deadline.
     */
    private static function validateWindow(mixed $w): void
    {
        if (!is_array($w) || array_is_list($w) || !in_array($w["source"] ?? null, ["section", "term"], true)) {
            throw new CorruptHistoryException();
        }
        $expected = $w["source"] === "term" ? ["publication_id", "source", "step"] : ["source"];
        if (array_key_exists("closes_at", $w)) {
            $expected[] = "closes_at";
            if (WaitlistPolicy::drawTime($w["closes_at"]) === null) {
                throw new CorruptHistoryException();
            }
        }
        $keys = array_keys($w);
        sort($keys);
        sort($expected);
        if ($keys !== $expected) {
            throw new CorruptHistoryException();
        }
        if ($w["source"] === "term") {
            new EntityId($w["publication_id"]);
            if (!is_int($w["step"]) || $w["step"] < 1 || $w["step"] > TermOfferWindows::MAXIMUM_STEPS) {
                throw new CorruptHistoryException();
            }
        }
    }
    public static function validateLottery(#[\SensitiveParameter] array $p): void
    {
        try {
            if (count($p) !== count(self::LOTTERY_FIELDS) || array_diff(array_keys($p), self::LOTTERY_FIELDS) !== []) {
                throw new CorruptHistoryException();
            }
            new EntityId($p["operation_id"]);
            if (
                !is_string($p["intent"]) || !preg_match('/^[a-f0-9]{64}$/D', $p["intent"]) ||
                !is_string($p["seed"]) || !preg_match('/^[a-f0-9]{64}$/D', $p["seed"]) ||
                !is_int($p["policy_position"]) || $p["policy_position"] < 1 || $p["policy_position"] > 1900 ||
                WaitlistPolicy::drawTime($p["lottery_draw_at"]) === null ||
                !is_array($p["drawn_entry_ids"]) || !array_is_list($p["drawn_entry_ids"]) ||
                count($p["drawn_entry_ids"]) > 100 ||
                count(array_unique($p["drawn_entry_ids"])) !== count($p["drawn_entry_ids"])
            ) {
                throw new CorruptHistoryException();
            }
            foreach ($p["drawn_entry_ids"] as $id) {
                new EntityId($id);
            }
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }
    /**
     * The lottery order for these requests under this seed: a keyed hash per request, so the recorded seed
     * reproduces the recorded order on replay. The seed comes from a cryptographically secure generator.
     *
     * @param list<string> $entries
     * @return list<string>
     */
    public static function drawOrder(string $seed, array $entries): array
    {
        $keys = [];
        foreach ($entries as $entry) {
            $keys[$entry] = hash_hmac("sha256", $entry, $seed);
        }
        uksort($keys, static fn(string $a, string $b): int => [$keys[$a], $a] <=> [$keys[$b], $b]);
        return array_keys($keys);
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
        $lottery = $event instanceof WaitlistLotteryWasDrawn;
        if (!$policy && !$offer && !$lottery && !($event instanceof WaitlistPlaceWasChanged)) {
            throw new CorruptHistoryException();
        }
        $p = $event->payload();
        if ($offer) {
            self::validateOffer($p);
        } elseif ($lottery) {
            self::validateLottery($p);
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
            "action" => $policy ? "policy" : ($lottery ? "lottery" : $p["action"]),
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
        if (!$policy && !$lottery && (!$offer || $p["action"] === "expired")) {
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
        if (WaitlistPolicy::orderingOf($p["policy"]) !== WaitlistPolicy::orderingOf($this->policy)) {
            // Ordering decides every waiting request's place, so it changes only while none waits.
            if ($this->active() !== []) {
                throw new CorruptHistoryException();
            }
            $this->lottery = null;
        }
        $this->policy = $p["policy"];
        $this->policyPosition = $event->playhead();
    }
    public function whenWaitlistLotteryWasDrawn(WaitlistLotteryWasDrawn $event): void
    {
        $p = $event->payload();
        self::validateLottery($p);
        $policy = WaitlistPolicy::from($this->policy);
        $at = $this->applyingAt;
        if (
            !$policy->ranked() || !$policy->lottery() || $this->lottery !== null ||
            $p["policy_position"] !== $this->policyPosition ||
            $p["lottery_draw_at"] !== $policy->lotteryDrawAt ||
            ($at !== null &&
                $at->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z') < $p["lottery_draw_at"]) ||
            $p["drawn_entry_ids"] !== self::drawOrder($p["seed"], $p["drawn_entry_ids"]) ||
            array_diff($p["drawn_entry_ids"], array_column($this->waiting(), "id")) !== [] ||
            // Request times need the recorded effective times the ledger supplies; a contextless framework
            // replay still verifies the seed, the order and that every drawn request was waiting.
            ($at !== null && $p["drawn_entry_ids"] !== self::drawOrder($p["seed"], $this->lotteryPool()))
        ) {
            throw new CorruptHistoryException();
        }
        $this->lottery = [
            "position" => $event->playhead(),
            "order" => array_flip($p["drawn_entry_ids"]),
        ];
    }
    public function whenWaitlistPlaceWasChanged(WaitlistPlaceWasChanged $event): void
    {
        $p = $event->payload();
        self::validate($p, false);
        if ($p["action"] === "requested") {
            $policy = WaitlistPolicy::from($this->policy);
            if (
                !$this->policy["enabled"] ||
                $event->playhead() > self::MAX_REQUEST_EVENT_POSITION ||
                $p["policy_position"] !== $this->policyPosition ||
                isset($this->entries[$p["entry_id"]]) ||
                $this->forStudent($p["student_id"]) !== null ||
                count($this->active()) >= $this->policy["maximum_active"] ||
                $policy->ranked() !== isset($p["priority"]) ||
                (isset($p["priority"]) && (
                    !$policy->validFacts($p["priority"]["facts"]) ||
                    $policy->place($p["priority"]["facts"]) !== $p["priority"]["group"]
                ))
            ) {
                throw new CorruptHistoryException();
            }
            if (isset($p["priority"])) {
                $this->placements[$p["entry_id"]] = [
                    "group" => $p["priority"]["group"],
                    "facts" => $p["priority"]["facts"],
                ];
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
                isset($this->offers[$p["entry_id"]]) && !$this->offerHeld($p["entry_id"])) ||
            ($p["action"] === "registered" && $this->lotteryPending())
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
            $window = $p["window"] ?? null;
            $closes = $window["closes_at"] ?? null;
            // An offer recorded before windows were recorded follows its section hours, uncapped.
            $source = $window["source"] ?? "section";
            $hoursMatch = $source === "term" ? $policy->termWindow() : $policy->offerHours === $p["offer_hours"];
            $deadlineMatch = self::recordedDeadline($at, $p["offer_hours"], $p["expires_at"], $closes);
            if (
                !$policy->timedOffers() ||
                $this->lotteryPending() ||
                isset($this->offers[$p["entry_id"]]) ||
                ($source === "section" && $policy->termWindow()) ||
                !$hoursMatch ||
                !$deadlineMatch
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
    /**
     * Whether a recorded deadline follows from its decision time: the window's end, or the close of registration
     * when that came first and still left at least an hour. Without a decision time only the shape is checked.
     */
    private static function recordedDeadline(
        ?\DateTimeImmutable $at,
        int $hours,
        string $expires,
        ?string $closes,
    ): bool {
        if ($closes === null) {
            return $at === null || self::offerDeadline($at, $hours) === $expires;
        }
        if ($closes !== $expires) {
            return false;
        }
        return $at === null || (self::offerDeadline($at, $hours) > $closes && self::offerDeadline($at, 1) <= $closes);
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
    /**
     * Active requests in policy order. First-accepted ordering keeps accepted position. Ranked ordering sorts
     * by recorded priority group, then the recorded lottery order for requests in the draw, then accepted
     * position for everyone else (including every request while no draw is recorded).
     */
    public function active(): array
    {
        $waiting = $this->waiting();
        if (($this->policy["ordering"] ?? WaitlistPolicy::FIFO) !== WaitlistPolicy::RANKED) {
            return $waiting;
        }
        $order = $this->lottery["order"] ?? [];
        usort($waiting, fn(array $a, array $b): int => $this->rankKey($a, $order) <=> $this->rankKey($b, $order));
        return $waiting;
    }
    /** Active requests in accepted position, the order of the indexed routing rows. */
    private function waiting(): array
    {
        return array_values(
            array_filter($this->entries, static fn(array $e): bool => $e["status"] === "active"),
        );
    }
    private function rankKey(array $entry, array $order): array
    {
        $drawn = $order[$entry["id"]] ?? null;
        return [
            $this->placements[$entry["id"]]["group"] ?? PHP_INT_MAX,
            $drawn === null ? 1 : 0,
            $drawn ?? $entry["position"],
        ];
    }
    /** Active requests accepted before the lottery draw time, in accepted position. */
    private function lotteryPool(): array
    {
        $drawAt = $this->policy["lottery_draw_at"] ?? null;
        if ($drawAt === null) {
            return [];
        }
        $boundary = new \DateTimeImmutable($drawAt);
        return array_values(array_map(
            static fn(array $entry): string => $entry["id"],
            array_filter(
                $this->waiting(),
                fn(array $entry): bool => new \DateTimeImmutable($this->requestedAt($entry["id"])) < $boundary,
            ),
        ));
    }
    /** The recorded placement of a request under a ranked policy, or null under first-accepted ordering. */
    public function placement(string $entry): ?array
    {
        return $this->placements[$entry] ?? null;
    }
    /**
     * History each waiting request may still need: an offer and its expiry, registration or withdrawal (two
     * events), plus a lottery draw not yet recorded. New requests and policy changes keep this room free, so every
     * waiting request can always be resolved within MAX_EVENTS.
     */
    public function resolutionReserve(): int
    {
        return 2 * count($this->active()) + ($this->lotteryPending() ? 1 : 0);
    }
    /** Whether a new request, with the reserve it brings, still fits before the request boundary and the cap. */
    public function requestFits(): bool
    {
        return $this->playhead() < self::MAX_REQUEST_EVENT_POSITION
        && $this->playhead() + 1 + $this->resolutionReserve() + 2 <= self::MAX_EVENTS;
    }
    /** Whether a policy change still leaves the reserve for every waiting request. */
    public function policyChangeFits(): bool
    {
        return $this->playhead() < 1900 && $this->playhead() + 1 + $this->resolutionReserve() <= self::MAX_EVENTS;
    }
    /** A ranked lottery policy whose draw is not yet recorded: nobody registers from the queue meanwhile. */
    public function lotteryPending(): bool
    {
        return ($this->policy["ordering"] ?? null) === WaitlistPolicy::RANKED
        && ($this->policy["within"] ?? null) === WaitlistPolicy::WITHIN_LOTTERY
        && $this->lottery === null;
    }
    /** Whether the pending lottery may be drawn at this authenticated instant. */
    public function lotteryDue(\DateTimeImmutable $at): bool
    {
        return $this->lotteryPending()
        && $at->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z') >= $this->policy["lottery_draw_at"];
    }
    /** @return list<string> The requests a draw at this point would order, in accepted position. */
    public function lotteryEntries(): array
    {
        return $this->lotteryPool();
    }
    /**
     * Plain scheduling facts for the scheduled offer run, stored beside the sealed state. next_due_at is the
     * earliest pending lottery draw or offer deadline (UTC), or NOTHING_DUE; timed_offers is 1 when the policy
     * offers open seats; held_offers counts recorded offers, each holding a seat until its deadline. Unreadable
     * policies count as offering seats, so the run never skips a section on a guess.
     *
     * @return array{next_due_at:string,timed_offers:int,held_offers:int}
     */
    public function schedule(): array
    {
        $times = array_column($this->offers, "expires_at");
        if ($this->lotteryPending()) {
            $times[] = $this->policy["lottery_draw_at"] ?? self::DUE_NOW;
        }
        try {
            $timed = $this->policy !== [] && WaitlistPolicy::from($this->policy)->timedOffers();
        } catch (\Throwable) {
            $timed = true;
        }
        $times = array_map(
            static fn(mixed $at): string => WaitlistPolicy::drawTime($at) ?? self::DUE_NOW,
            $times,
        );
        return [
            "next_due_at" => $times === [] ? self::NOTHING_DUE : min($times),
            "timed_offers" => $timed ? 1 : 0,
            "held_offers" => count($this->offers),
        ];
    }
    public function lotteryDrawn(): bool
    {
        return $this->lottery !== null;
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
            }, $this->waiting()),
        ] + ($this->offers === [] ? [] : ["offers" => $this->offers]) + $this->orderingProjection();
    }
    /** Ranked placements and the recorded draw for waiting requests; absent under first-accepted ordering. */
    private function orderingProjection(): array
    {
        $waiting = array_column($this->waiting(), "id");
        $priority = [];
        foreach ($waiting as $id) {
            if (isset($this->placements[$id])) {
                $priority[$id] = $this->placements[$id];
            }
        }
        return ($priority === [] ? [] : ["priority" => $priority]) + ($this->lottery === null ? [] : [
            "lottery" => [
                "position" => $this->lottery["position"],
                "order" => array_values(array_filter(
                    array_keys($this->lottery["order"]),
                    static fn(string $id): bool => in_array($id, $waiting, true),
                )),
            ],
        ]);
    }
    public function __debugInfo(): array
    {
        return ["waitlist" => "[restricted waitlist history]"];
    }
}
