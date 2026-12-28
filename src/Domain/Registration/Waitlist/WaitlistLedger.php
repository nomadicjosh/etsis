<?php

declare(strict_types=1);

namespace Domain\Registration\Waitlist;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;

/** Internal verified boundary. Callers own authorization, section locks and the atomic business transaction. */
final readonly class WaitlistLedger
{
    public function __construct(
        private WaitlistRepository $records,
        private HistoricalEventStore $history,
        private WaitlistOutcomeNotifications $notifications,
    ) {
    }
    public static function budget(bool $coordinated = false): HistoryReadBudget
    {
        // Coordinated confirmation shares one allowance across its initial and final replays.
        return new HistoryReadBudget(
            maximumPages: $coordinated ? 550 : 400,
            maximumEvents: $coordinated ? 9000 : 6000,
            maximumBytes: $coordinated ? 8_388_608 : 4_194_304,
            maximumMilliseconds: 5000,
        );
    }
    public function load(EntityId $section, HistoryReadBudget $budget): SectionWaitlist
    {
        $current = $this->records->current($section);
        $root = SectionWaitlist::root(new WaitlistId($section->value));
        if ($current === null && $this->history->latest($this->stream($section)) === null) {
            if ($this->records->active($section) !== []) {
                throw new CorruptHistoryException();
            }
            return $root;
        }
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream($section), $cursor);
            if ($page->throughVersion > SectionWaitlist::MAX_EVENTS) {
                throw new CorruptHistoryException();
            }
            foreach ($page->events as $stored) {
                $root->accept($stored);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if (
            $current === null ||
            $root->playhead() !== $page->throughVersion ||
            $root->playhead() !== $current["version"]
        ) {
            throw new ConcurrentModificationException(
                "The waitlist changed or its source disagrees. Refresh it.",
            );
        }
        $this->verifyProjection($section, $root, $current);
        return $root;
    }

    public function batchRead(EntityId $section, HistoryReadBudget $budget, WaitlistBatchRead $read): SectionWaitlist
    {
        $budget->checkTime();
        if ($read->section->value !== $section->value) {
            throw new CorruptHistoryException();
        }
        if ($read->root === null) {
            $this->rememberBatchHead($read, $this->load($section, $budget));
        }
        $root = $read->root;
        $head = $this->history->latest($this->stream($section));
        $current = $this->records->current($section);
        if (
            $root === null || $head === null || $current === null || $head->hash !== $read->headHash
            || $head->event->playhead() !== $root->playhead() || $current['version'] !== $root->playhead()
        ) {
            throw new ConcurrentModificationException(
                \Codefy\Framework\Helpers\trans('The coordinated waitlist changed before completion. Review again.'),
            );
        }
        $this->verifyProjection($section, $root, $current);
        $budget->checkTime();
        return $root;
    }

    public function rememberBatchHead(WaitlistBatchRead $read, SectionWaitlist $root): void
    {
        $head = $this->history->latest($this->stream($read->section));
        if ($head === null || $root->playhead() !== $head->event->playhead()) {
            throw new CorruptHistoryException();
        }
        $read->root = $root;
        $read->headHash = $head->hash;
    }

    private function verifyProjection(EntityId $section, SectionWaitlist $root, array $current): void
    {
        if (
            !hash_equals(
                WaitlistPolicy::hash($root->projection()),
                WaitlistPolicy::hash($current["projection"]),
            )
        ) {
            throw new CorruptHistoryException();
        }
        $active = array_map(static function (array $row): array {
            unset($row["section_id"]);
            return $row;
        }, $this->records->active($section));
        if (
            !hash_equals(
                WaitlistPolicy::hash($root->projection()["active"]),
                WaitlistPolicy::hash($active),
            )
        ) {
            throw new CorruptHistoryException();
        }
    }

    public function verifyOperation(EntityId $operation): void
    {
        if ($this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
    }
    public function verifyIndexedEntry(array $row, SectionWaitlist $root): array
    {
        $entry = $root->entries()[$row['id']] ?? throw new CorruptHistoryException();
        $indexed = $entry;
        unset($indexed['changed_at'], $row['section_id']);
        if (!hash_equals(WaitlistPolicy::hash($indexed), WaitlistPolicy::hash($row))) {
            throw new CorruptHistoryException();
        }
        return $entry;
    }

    /** The caller has verified the enrollment and holds its student, person and section locks. */
    public function completedEntryFor(
        EntityId $enrollment,
        EntityId $section,
        EntityId $student,
        EntityId $person,
    ): ?EntityId {
        $row = $this->records->completedForEnrollment($enrollment, $section, $student, $person);
        if ($row === null) {
            return null;
        }
        $entry = $this->verifyIndexedEntry($row, $this->load($section, self::budget()));
        return new EntityId($entry['id']);
    }

    /** The coordinator owns current authorization and the student/section/course locks. */
    public function verifyCreditChoice(
        \Domain\Registration\ValueObject\SelectedRegistrationCredits $choice,
        \Domain\Registration\Section $section,
        \Domain\Catalog\Course $course,
        HistoryReadBudget $budget,
    ): void {
        \Domain\Registration\Service\RegistrationCreditEvidence::selected(
            $choice,
            $section,
            $course,
            $this->history,
            $budget
        );
    }

    public function append(
        EntityId $section,
        SectionWaitlist $root,
        #[\SensitiveParameter] array $payload,
        bool $policy,
        #[\SensitiveParameter] EventContext $context,
    ): void {
        if ($root->playhead() >= SectionWaitlist::MAX_EVENTS) {
            throw new ValidationException([
                [
                    "field" => "waitlist",
                    "message" =>
                        "This waitlist reached its bounded history allowance. No partial decision was saved.",
                ],
            ]);
        }
        $payload["intent"] = SectionWaitlist::intent($payload, $context->reason ?? "");
        $class = $policy ? WaitlistPolicyWasSet::class : WaitlistPlaceWasChanged::class;
        $event = $class
        ::occur(new WaitlistId($section->value), $payload, [
                "__aggregate_type" => "section_waitlist",
            ])
            ->withPlayhead($root->playhead() + 1);
        $expected = $root->playhead();
        $receipt = $this->history->append(
            $this->stream($section),
            new EntityId($payload["operation_id"]),
            $expected,
            $context,
            [$event],
        );
        if ($receipt["last_version"] !== $expected + 1) {
            throw new CorruptHistoryException();
        }
        $offered = !$policy && $root->offerFor($payload["entry_id"]) !== null;
        $root->applyAccepted($event, $context);
        $entry = $policy ? null : $root->entries()[$payload["entry_id"]];
        $this->records->save($section, $expected, $root->projection(), $entry, $root->schedule());
        if ($entry !== null) {
            $this->notifications->record(
                $section,
                new EntityId($payload['operation_id']),
                $expected + 1,
                $entry,
                $context->effectiveAt ?? throw new CorruptHistoryException(),
                declinedOffer: $offered && $entry["status"] === "cancelled",
            );
        }
    }

    /**
     * Issue or expire one timed seat offer. The caller holds the section lock, owns the transaction and
     * supplies trusted attribution; the aggregate verifies the policy window and deadline on append and replay.
     */
    public function appendOffer(
        EntityId $section,
        SectionWaitlist $root,
        #[\SensitiveParameter] array $payload,
        #[\SensitiveParameter] EventContext $context,
    ): void {
        if ($root->playhead() >= SectionWaitlist::MAX_EVENTS) {
            throw new ValidationException([
                [
                    "field" => "waitlist",
                    "message" =>
                        "This waitlist reached its bounded history allowance. No partial decision was saved.",
                ],
            ]);
        }
        $payload["intent"] = SectionWaitlist::intent($payload, $context->reason ?? "");
        $event = WaitlistOfferWasChanged::occur(new WaitlistId($section->value), $payload, [
            "__aggregate_type" => "section_waitlist",
        ])->withPlayhead($root->playhead() + 1);
        $expected = $root->playhead();
        $receipt = $this->history->append(
            $this->stream($section),
            new EntityId($payload["operation_id"]),
            $expected,
            $context,
            [$event],
        );
        if ($receipt["last_version"] !== $expected + 1) {
            throw new CorruptHistoryException();
        }
        $root->applyAccepted($event, $context);
        $entry = $root->entries()[$payload["entry_id"]];
        $this->records->save(
            $section,
            $expected,
            $root->projection(),
            $payload["action"] === "expired" ? $entry : null,
            $root->schedule(),
        );
        $this->notifications->record(
            $section,
            new EntityId($payload["operation_id"]),
            $expected + 1,
            $entry,
            $context->effectiveAt ?? throw new CorruptHistoryException(),
            $payload["action"] === "offered" ? "offered" : null,
        );
    }
    /**
     * Record the one lottery draw for a ranked section. The caller holds the section lock, owns the
     * transaction and supplies trusted attribution; the aggregate reproduces the order from the seed.
     */
    public function appendLottery(
        EntityId $section,
        SectionWaitlist $root,
        #[\SensitiveParameter] array $payload,
        #[\SensitiveParameter] EventContext $context,
    ): void {
        if ($root->playhead() >= SectionWaitlist::MAX_EVENTS) {
            throw new ValidationException([
                [
                    "field" => "waitlist",
                    "message" =>
                        "This waitlist reached its bounded history allowance. No partial decision was saved.",
                ],
            ]);
        }
        $payload["intent"] = SectionWaitlist::intent($payload, $context->reason ?? "");
        $event = WaitlistLotteryWasDrawn::occur(new WaitlistId($section->value), $payload, [
            "__aggregate_type" => "section_waitlist",
        ])->withPlayhead($root->playhead() + 1);
        $expected = $root->playhead();
        $receipt = $this->history->append(
            $this->stream($section),
            new EntityId($payload["operation_id"]),
            $expected,
            $context,
            [$event],
        );
        if ($receipt["last_version"] !== $expected + 1) {
            throw new CorruptHistoryException();
        }
        $root->applyAccepted($event, $context);
        $this->records->save($section, $expected, $root->projection(), null, $root->schedule());
    }
    /**
     * Record the plain scheduling facts of a verified root if the stored ones differ, for example on a state
     * saved before they existed. The caller holds the section lock and owns the transaction.
     */
    public function rememberSchedule(EntityId $section, SectionWaitlist $root): void
    {
        $this->records->rememberSchedule($section, $root->playhead(), $root->schedule());
    }
    private function stream(EntityId $section): StreamReference
    {
        return new StreamReference(new WaitlistId($section->value), "section_waitlist");
    }
}
