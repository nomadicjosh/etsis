<?php

declare(strict_types=1);

namespace Domain\Registration\Waitlist;

use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Registration\Section;
use Domain\Registration\Service\RegistrationWindowService;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Service\StudentActivityLedger;
use Domain\Student\Service\StudentPrimaryProgramLedger;

/**
 * Timed seat offers for sections whose retained waitlist policy selects them. Offers are issued to the next
 * eligible accepted requests for open seats, expire at their recorded deadline and pass the seat on. The window
 * is the section's hours or the term's published step at offer time; a deadline never outlives the term's
 * registration window, and no offer is issued when less than an hour of registration would remain.
 */
final readonly class WaitlistOfferService
{
    /** The attributed actor of scheduled and automatic offer decisions; it holds no sign-in or permission. */
    public const string SYSTEM_ACTOR = "0000000000000000WA1T0FFERS";
    /**
     * Eligibility checks per section per pass. It covers the longest queue a section may hold, so ineligible
     * requests at the front can never keep an open seat from an eligible request further back. Checks run only
     * while a seat is open and stop once every open seat is offered.
     */
    public const int MAXIMUM_CHECKS = WaitlistPolicy::MAXIMUM_ACTIVE;
    public const int MAXIMUM_SWEEP = 500;
    /** Pages one scheduled pass walks before it stops and reports that sections remain. */
    public const int MAXIMUM_PAGES = 100;
    private const string OFFERED_REASON =
    "An open seat was offered to the next eligible accepted waitlist request under the section's timed offer policy.";
    private const string EXPIRED_REASON =
    "The waitlist seat offer deadline passed without registration; the seat passes to the next request.";
    private const string CAPPED_REASON =
    "An open seat was offered to the next eligible accepted waitlist request under the section's timed offer policy; " .
    "the deadline is the close of the term's registration window.";
    private const string LOTTERY_REASON =
    "The section's lottery draw time passed; requests accepted before it were ordered by a recorded random draw.";

    public function __construct(
        private WaitlistLedger $ledger,
        private WaitlistRepository $records,
        private RegistrationRepository $registration,
        private AdmissionsRepository $admissions,
        private StudentActivityLedger $activity,
        private StudentPrimaryProgramLedger $programs,
        private UnitOfWork $transactions,
        private StudentAccess $access,
        private AccessRepository $roles,
        private AuditTrail $audit,
        private Clock $clock,
        private WaitlistOfferWindowService $windows,
        private RegistrationWindowService $registrationWindows,
    ) {
    }

    /**
     * Record a due lottery draw, then expired offers, then offer open seats in policy order. The caller holds
     * the section lock and owns the transaction. Eligibility checks are previews: they read and record nothing.
     *
     * @return array{drawn:int,expired:int,offered:int,skipped:int,closing:int}
     */
    public function refresh(EntityId $section, ?EntityId $actor = null): array
    {
        $root = $this->ledger->load($section, WaitlistLedger::budget());
        $result = $this->decide($section, $root, $actor ?? new EntityId(self::SYSTEM_ACTOR));
        // Keep the plain scheduling facts the next run selects sections by in step with the verified root.
        $this->ledger->rememberSchedule($section, $root);
        return $result;
    }

    /** @return array{drawn:int,expired:int,offered:int,skipped:int,closing:int} */
    private function decide(EntityId $section, SectionWaitlist $root, EntityId $actor): array
    {
        $now = $this->clock->now();
        $result = ["drawn" => 0, "expired" => 0, "offered" => 0, "skipped" => 0, "closing" => 0];
        if ($root->lotteryDue($now)) {
            $seed = bin2hex(random_bytes(32));
            $operation = DerivedIdentity::from($section, "waitlist.lottery." . $root->playhead());
            $this->ledger->appendLottery($section, $root, [
                "operation_id" => $operation->value,
                "policy_position" => $root->policyPosition(),
                "lottery_draw_at" => $root->policy()["lottery_draw_at"],
                "seed" => $seed,
                "drawn_entry_ids" => SectionWaitlist::drawOrder($seed, $root->lotteryEntries()),
            ], new EventContext($actor, $now, $operation, reason: self::LOTTERY_REASON));
            $result["drawn"] = 1;
        }
        if ($root->lotteryPending()) {
            return $result;
        }
        $lapsed = array_filter(
            $root->offers(),
            static fn(string $entry): bool => !$root->offerOpen($entry, $now),
            ARRAY_FILTER_USE_KEY,
        );
        foreach ($lapsed as $id => $offer) {
            $entry = $root->entries()[$id] ?? throw new CorruptHistoryException();
            $operation = DerivedIdentity::from(
                new EntityId($id),
                "waitlist.offer_expired." . $offer["offered_position"],
            );
            $this->ledger->appendOffer($section, $root, [
                "operation_id" => $operation->value,
                "action" => "expired",
                "entry_id" => $id,
                "student_id" => $entry["student_id"],
                "person_id" => $entry["person_id"],
                "policy_position" => $entry["policy_position"],
                "expires_at" => $offer["expires_at"],
                "offer_hours" => $offer["offer_hours"],
            ], new EventContext($actor, $now, $operation, reason: self::EXPIRED_REASON));
            ++$result["expired"];
        }
        $policy = WaitlistPolicy::from($root->policy());
        if (!$policy->timedOffers()) {
            return $result;
        }
        $offering = $this->registration->section($section);
        $course = $this->registration->courseForSection($offering);
        if (!$offering->active || !$course->active) {
            return $result;
        }
        $slots = max(0, $offering->capacity - $this->registration->sectionCount($section))
        - $root->heldForOthers(null, $now);
        $checked = 0;
        $window = false;
        foreach ($root->active() as $entry) {
            if ($slots <= 0 || $checked >= self::MAXIMUM_CHECKS) {
                break;
            }
            if ($root->offerFor($entry["id"]) !== null) {
                continue;
            }
            // Read the window once, only when a seat could be offered.
            $window = $window === false ? $this->window($offering, $policy, $now) : $window;
            if ($window === null) {
                break;
            }
            if ($window === "closing") {
                ++$result["closing"];
                --$slots;
                continue;
            }
            ++$checked;
            if (!$this->eligible($entry, $section, $now)) {
                ++$result["skipped"];
                continue;
            }
            $operation = DerivedIdentity::from(new EntityId($entry["id"]), "waitlist.offer." . $root->playhead());
            $this->ledger->appendOffer($section, $root, [
                "operation_id" => $operation->value,
                "action" => "offered",
                "entry_id" => $entry["id"],
                "student_id" => $entry["student_id"],
                "person_id" => $entry["person_id"],
                "policy_position" => $entry["policy_position"],
                "expires_at" => $window["expires_at"],
                "offer_hours" => $window["offer_hours"],
                "window" => $window["window"],
            ], new EventContext(
                $actor,
                $now,
                $operation,
                reason: isset($window["window"]["closes_at"]) ? self::CAPPED_REASON : self::OFFERED_REASON,
            ));
            ++$result["offered"];
            --$slots;
        }
        return $result;
    }

    /**
     * Authorized staff draw a due lottery and issue due offers now for one section instead of waiting for
     * the scheduled job. Neither happens before its time.
     *
     * @return array{drawn:int,expired:int,offered:int,skipped:int,closing:int}
     */
    public function issue(EntityId $section): array
    {
        $actor = $this->staff();
        return $this->transactions->run(function () use ($section, $actor): array {
            $this->roles->lock();
            $this->registration->lockSection($section);
            $this->staff($actor);
            $result = $this->refresh($section, $actor);
            $this->audit->record($actor, "waitlist.offers_issued", $section);
            $this->staff($actor);
            return $result;
        });
    }

    /**
     * A bounded scheduled pass, $limit sections per page in identity order, continuing after the last section of
     * each page so later sections are never left behind. It stops after $pages pages and then reports that
     * sections remain. Each section commits separately, so a rerun repeats nothing already recorded and one
     * unavailable section never blocks the others.
     *
     * By default the pass checks only sections that may have work now: a lottery draw or offer deadline that has
     * arrived, a seat-offering policy with fewer counted enrollments than capacity, or scheduling facts not yet
     * recorded. Every other section would record nothing, so it is not replayed. With $everySection the pass
     * verifies and refreshes every section with waiting requests, correcting any scheduling facts that differ.
     *
     * @return array{sections:int,drawn:int,expired:int,offered:int,skipped:int,closing:int,unavailable:int,more:bool}
     */
    public function sweep(int $limit, int $pages = self::MAXIMUM_PAGES, bool $everySection = false): array
    {
        $limit = max(1, min(self::MAXIMUM_SWEEP, $limit));
        $pages = max(1, min(self::MAXIMUM_PAGES, $pages));
        $result = ["sections" => 0, "drawn" => 0, "expired" => 0, "offered" => 0, "skipped" => 0, "closing" => 0,
            "unavailable" => 0, "more" => false];
        $after = null;
        $now = $this->clock->now()->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z');
        for ($page = 0; $page < $pages; $page++) {
            $sections = $everySection
            ? $this->records->sectionsWithActiveRequests($limit + 1, $after)
            : $this->records->sectionsDue($limit + 1, $now, $after);
            $result["more"] = count($sections) > $limit;
            $batch = array_slice($sections, 0, $limit);
            $this->sweepPage($batch, $result);
            $after = $batch === [] ? null : $batch[array_key_last($batch)];
            if (!$result["more"]) {
                break;
            }
        }
        return $result;
    }

    /**
     * @param list<string> $sections
     * @param array<string, int|bool> $result
     */
    private function sweepPage(array $sections, array &$result): void
    {
        foreach ($sections as $id) {
            $section = new EntityId($id);
            try {
                $counts = $this->transactions->run(function () use ($section): array {
                    $this->registration->lockSection($section);
                    return $this->refresh($section);
                });
            } catch (
                CorruptHistoryException | ConcurrentModificationException | HistoryReadLimitException
                | RecordNotFoundException | \Domain\Shared\Exception\ValidationException
            ) {
                ++$result["unavailable"];
                continue;
            }
            ++$result["sections"];
            foreach (["drawn", "expired", "offered", "skipped", "closing"] as $key) {
                $result[$key] += $counts[$key];
            }
        }
    }

    /**
     * The window an offer issued now receives: hours, deadline and the recorded source. Null when the section
     * follows term windows the term has not published; "closing" when less than an hour of the term's
     * registration window remains, or none is configured. The caller holds the section lock; this reads the
     * term's verified publications and locks the term after the section, as registration does.
     *
     * @return array{offer_hours:int,expires_at:string,window:array}|"closing"|null
     */
    private function window(Section $offering, WaitlistPolicy $policy, \DateTimeImmutable $now): array|string|null
    {
        if ($policy->termWindow()) {
            $published = $this->windows->current($offering->termId);
            if ($published === null) {
                return null;
            }
            $step = TermOfferWindows::stepAt($published["definition"], $now);
            $hours = $step["offer_hours"];
            $source = ["source" => "term", "publication_id" => $published["publication_id"], "step" => $step["step"]];
        } else {
            $hours = $policy->offerHours ?? throw new CorruptHistoryException();
            $source = ["source" => "section"];
        }
        try {
            $registration = $this->registrationWindows->checked(
                $offering->termId,
                $this->registration->window($offering->termId),
            );
        } catch (RecordNotFoundException) {
            return "closing";
        }
        $closes = $registration->dates->end?->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z')
        ?? throw new CorruptHistoryException();
        $deadline = SectionWaitlist::offerDeadline($now, $hours);
        if ($closes >= $deadline) {
            return ["offer_hours" => $hours, "expires_at" => $deadline, "window" => $source];
        }
        if ($closes < SectionWaitlist::offerDeadline($now, 1)) {
            return "closing";
        }
        return ["offer_hours" => $hours, "expires_at" => $closes, "window" => $source + ["closes_at" => $closes]];
    }

    /** Preview only: the student is active, unrestricted and has no enrollment in this section. */
    private function eligible(array $entry, EntityId $section, \DateTimeImmutable $now): bool
    {
        try {
            $student = new EntityId($entry["student_id"]);
            $learner = $this->admissions->student($student);
            if ($learner->personId->value !== $entry["person_id"] || !$learner->active) {
                return false;
            }
            $this->activity->verify($learner);
            $this->programs->verify($learner);
            return $this->registration->enrollment($student, $section) === null &&
            $this->registration->blockingRestriction($learner->personId, $now, false) === null;
        } catch (
            CorruptHistoryException | RecordNotFoundException | ConcurrentModificationException
            | HistoryReadLimitException
        ) {
            return false;
        }
    }

    private function staff(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission(WaitlistService::DUTY);
        if (
            $this->access->requirePermission("sis:registration:manage")->value !== $actor->value ||
            ($expected !== null && $expected->value !== $actor->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }
}
