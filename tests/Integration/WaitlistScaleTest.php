<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Registration\Waitlist\SectionWaitlist;
use Domain\Registration\Waitlist\WaitlistLedger;
use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Restriction;
use Infrastructure\Persistence\Repository\SqlRestrictionRepository;
use PHPUnit\Framework\TestCase;
use SisFixture;
use Tests\Support\WorkflowRecoveryFixture;

/**
 * Waitlists at scale: full queues, many sections and long histories. Fictional students and sections only.
 * The same cases run on SQLite and, with explicit native qualification opt-in, on a disposable native database.
 */
final class WaitlistScaleTest extends TestCase
{
    private ?WorkflowRecoveryFixture $native = null;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/SisFixture.php";
    }

    protected function tearDown(): void
    {
        $this->native?->close();
        $this->native = null;
    }

    /** A fresh fictional fixture: in-memory SQLite, or the opted-in disposable native database. */
    private function fixture(): SisFixture
    {
        if (getenv("ETSIS_WORKFLOW_NATIVE_QUALIFICATION") !== "1") {
            return new SisFixture();
        }
        require_once dirname(__DIR__) . "/Support/WorkflowRecoveryFixture.php";
        $this->native = new WorkflowRecoveryFixture();
        return $this->native->sis;
    }

    private function policy(SisFixture $s, EntityId $section, WaitlistPolicy $policy): void
    {
        $service = $s->waitlists();
        $r = $service->reviewPolicy(
            $section,
            $policy->describe(),
            $service->policy($section)["version"],
            "Fictional timed offer approval.",
        );
        $service->confirmPolicy(
            $section,
            new EntityId($r["operation_id"]),
            $r["policy"],
            $r["version"],
            $r["reason"],
            $r["review_token"],
        );
    }

    private function join(SisFixture $s, EntityId $student, EntityId $section): string
    {
        $service = $s->waitlists();
        $r = $service->review($student, $section, "requested", true, null);
        return $service->confirm(
            $student,
            $section,
            new EntityId($r["operation_id"]),
            $r["action"],
            true,
            $r["revision"],
            $r["review_token"],
            $r["reason"],
        )["entry_id"];
    }

    private function drop(SisFixture $s, EntityId $student, EntityId $section): void
    {
        $r = $s->drops->review($student, $section);
        $s->drops->commit(
            $student,
            $section,
            new EntityId($r["enrollment_id"]),
            $r["version"],
            new EntityId($r["operation_id"]),
            $r["revision"],
            $r["effective_on"],
        );
    }

    private function root(SisFixture $s, EntityId $section): SectionWaitlist
    {
        return $s->waitlistLedger()->load($section, WaitlistLedger::budget());
    }

    private function block(SisFixture $s, EntityId $person): void
    {
        new SqlRestrictionRepository($s->sql)->add(new Restriction(
            EntityId::generate(),
            $person,
            "NOREG",
            100,
            new DateRange(new DateTimeImmutable("2026-01-01")),
            true,
        ));
    }

    /**
     * A full one-seat section with a timed-offer policy and $waiting requests.
     *
     * @return array{0:SisFixture,1:\Domain\Registration\Section,2:\Domain\Student\Student,3:list<mixed>,4:list<string>}
     */
    private function queue(int $waiting, int $limit = 100, ?SisFixture $s = null, int $hours = 48): array
    {
        $s ??= $this->fixture();
        $section = $s->section(capacity: 1);
        $filler = $s->student($s->user());
        $s->service->register($filler->id, $section->id, true);
        $this->policy($s, $section->id, new WaitlistPolicy(true, $limit, WaitlistPolicy::TIMED_OFFER, $hours));
        $students = $entries = [];
        for ($i = 0; $i < $waiting; $i++) {
            $students[] = $student = $s->student($s->user());
            $entries[] = $this->join($s, $student->id, $section->id);
        }
        return [$s, $section, $filler, $students, $entries];
    }

    public function testAnEligibleRequestBehindThirtyIneligibleRequestsReceivesTheOpenSeat(): void
    {
        [$s, $section, $filler, $students, $entries] = $this->queue(31);
        foreach (array_slice($students, 0, 30) as $student) {
            $this->block($s, $student->personId);
        }
        $this->drop($s, $filler->id, $section->id);
        $result = $s->waitlistOffers()->sweep(10);
        self::assertSame(1, $result["offered"]);
        self::assertSame(30, $result["skipped"]);
        $root = $this->root($s, $section->id);
        self::assertNotNull($root->offerFor($entries[30]));
        self::assertCount(1, $root->offers());
        self::assertSame($entries, array_column($root->active(), "id"));
    }

    public function testOneScheduledRunReachesEverySectionAcrossSeveralPages(): void
    {
        $s = $this->fixture();
        $sections = [];
        for ($i = 0; $i < 5; $i++) {
            [, $section, $filler, , $entries] = $this->queue(1, 50, $s);
            $this->drop($s, $filler->id, $section->id);
            $sections[] = [$section, $entries[0]];
        }
        $result = $s->waitlistOffers()->sweep(2);
        self::assertSame(5, $result["offered"]);
        foreach ($sections as [$section, $entry]) {
            self::assertNotNull($this->root($s, $section->id)->offerFor($entry));
        }
    }

    /** Record policy events directly until the stream reaches $through, as repeated staff policy decisions would. */
    private function padPolicy(SisFixture $s, EntityId $section, int $through): void
    {
        $ledger = $s->waitlistLedger();
        $root = $this->root($s, $section);
        $policy = $root->policy();
        $s->transactions->run(function () use ($s, $section, $ledger, $root, $policy, $through): void {
            while ($root->playhead() < $through) {
                $operation = EntityId::generate();
                $ledger->append(
                    $section,
                    $root,
                    ["operation_id" => $operation->value, "policy" => $policy],
                    true,
                    new EventContext($s->access->actor, $s->clock->now(), $operation, reason: "Fictional renewal."),
                );
            }
        });
    }

    /** Review and confirm one policy change through the staff workflow. */
    private function editPolicy(SisFixture $s, EntityId $section, int $hours): void
    {
        $this->policy($s, $section, new WaitlistPolicy(true, 100, WaitlistPolicy::TIMED_OFFER, $hours));
    }

    /**
     * Offer and expire every waiting request in turn, one scheduled run per offer deadline.
     *
     * @return array{expired:int,unavailable:int}
     */
    private function resolveByExpiry(SisFixture $s, int $runs, int $hours = 1): array
    {
        $totals = ["expired" => 0, "unavailable" => 0];
        $offers = $s->waitlistOffers();
        $offers->sweep(10);
        for ($run = 0; $run < $runs; $run++) {
            $s->clock->time = $s->clock->time->modify("+" . ($hours + 1) . " hours");
            $result = $offers->sweep(10);
            $totals["expired"] += $result["expired"];
            $totals["unavailable"] += $result["unavailable"];
        }
        return $totals;
    }

    public function testPolicyChangesCannotSpendTheHistoryReservedForWaitingRequests(): void
    {
        [$s, $section, $filler, , $entries] = $this->queue(51, hours: 1);
        // Fifty-one waiting requests need up to 102 events (an offer and its expiry each). Staff may change the
        // policy while that much history remains after the change, and not once it would cut into it.
        $this->padPolicy($s, $section->id, SectionWaitlist::MAX_EVENTS - 103);
        $this->editPolicy($s, $section->id, 2);
        self::assertSame(SectionWaitlist::MAX_EVENTS - 102, $this->root($s, $section->id)->playhead());
        $history = \EventStoreFixture::historyDigest($s->sql);
        try {
            $this->editPolicy($s, $section->id, 1);
            self::fail("A policy change spent history reserved for waiting requests.");
        } catch (ValidationException $error) {
            self::assertStringContainsString("reserved", json_encode($error->errors, JSON_THROW_ON_ERROR));
            self::assertSame($history, \EventStoreFixture::historyDigest($s->sql));
        }
        $this->drop($s, $filler->id, $section->id);
        self::assertSame(["expired" => 51, "unavailable" => 0], $this->resolveByExpiry($s, 51, 2));
        $root = $this->root($s, $section->id);
        self::assertSame([], $root->active());
        self::assertSame(SectionWaitlist::MAX_EVENTS, $root->playhead());
        foreach ($entries as $entry) {
            self::assertSame("expired", $root->entries()[$entry]["status"]);
            self::assertSame("expired", $s->sql->one("sis_registration_updates", ["entry_id" => $entry])["status"]);
        }
    }

    /**
     * A section of $capacity seats, all taken, with $policy and $waiting requests; $facts gives each request's
     * recorded priority facts by index.
     *
     * @return array{0:\Domain\Registration\Section,1:list<mixed>,2:list<mixed>,3:list<string>}
     */
    private function fullSection(
        SisFixture $s,
        int $capacity,
        WaitlistPolicy $policy,
        int $waiting,
        ?callable $facts = null,
    ): array {
        $section = $s->section(capacity: $capacity);
        $fillers = [];
        for ($i = 0; $i < $capacity; $i++) {
            $fillers[] = $filler = $s->student($s->user());
            $s->service->register($filler->id, $section->id, true);
        }
        $this->policy($s, $section->id, $policy);
        $students = $entries = [];
        for ($i = 0; $i < $waiting; $i++) {
            $students[] = $student = $s->student($s->user());
            if ($facts !== null) {
                $s->waitlistFacts[$student->id->value] = $facts($i);
            }
            $entries[] = $this->join($s, $student->id, $section->id);
        }
        return [$section, $fillers, $students, $entries];
    }

    /**
     * Run one scheduled pass, check that open offers never exceed open seats and went to the earliest waiting
     * requests in policy order, and that an immediate rerun records nothing.
     *
     * @return array<string, int|bool>
     */
    private function checkedSweep(SisFixture $s, EntityId $section, int $capacity): array
    {
        $result = $s->waitlistOffers()->sweep(10);
        $root = $this->root($s, $section);
        $open = array_keys(array_filter(
            $root->offers(),
            static fn(string $entry): bool => $root->offerOpen($entry, $s->clock->now()),
            ARRAY_FILTER_USE_KEY,
        ));
        self::assertLessThanOrEqual($capacity - $s->registration->sectionCount($section), count($open));
        $order = array_column($root->active(), "id");
        sort($open);
        $expected = array_slice($order, 0, count($open));
        sort($expected);
        self::assertSame($expected, $open, "Offers skipped an earlier waiting request.");
        $history = \EventStoreFixture::historyDigest($s->sql);
        $rerun = $s->waitlistOffers()->sweep(10);
        self::assertSame(0, $rerun["offered"] + $rerun["expired"] + $rerun["drawn"]);
        self::assertSame($history, \EventStoreFixture::historyDigest($s->sql));
        return $result;
    }

    /** Every request has exactly one owner notice, carrying its final outcome. */
    private function oneNoticeEach(SisFixture $s, EntityId $section, array $entries): void
    {
        $root = $this->root($s, $section);
        foreach ($entries as $entry) {
            $rows = $s->sql->rows("sis_registration_updates", ["entry_id" => $entry]);
            $status = $root->entries()[$entry]["status"];
            if ($status === "active") {
                // A waiting request has a notice only while it holds an offer.
                self::assertCount($root->offerFor($entry) === null ? 0 : 1, $rows);
                self::assertSame($root->offerFor($entry) === null ? [] : ["offered"], array_column($rows, "status"));
                continue;
            }
            self::assertCount(1, $rows);
            self::assertSame($status, $rows[0]["status"]);
        }
    }

    public function testAFullHundredRequestQueueIsOfferedInOrderThroughRegistrationsAndExpiries(): void
    {
        $s = $this->fixture();
        [$section, $fillers, $students, $entries] = $this->fullSection(
            $s,
            3,
            new WaitlistPolicy(true, 100, WaitlistPolicy::TIMED_OFFER, 1),
            100,
        );
        self::assertCount(100, $this->root($s, $section->id)->active());
        $this->drop($s, $fillers[0]->id, $section->id);
        $this->drop($s, $fillers[1]->id, $section->id);
        $index = array_flip($entries);
        $offered = $registered = $expired = 0;
        for ($run = 0; $run < 120 && $this->root($s, $section->id)->active() !== []; $run++) {
            $result = $this->checkedSweep($s, $section->id, 3);
            $offered += $result["offered"];
            $expired += $result["expired"];
            // Every third request offered a seat registers, then leaves again; the others let the offer lapse.
            foreach (array_keys($this->root($s, $section->id)->offers()) as $entry) {
                if ($index[$entry] % 3 === 0) {
                    $s->service->register($students[$index[$entry]]->id, $section->id, true);
                    $this->drop($s, $students[$index[$entry]]->id, $section->id);
                    ++$registered;
                }
            }
            $s->clock->time = $s->clock->time->modify("+2 hours");
        }
        $root = $this->root($s, $section->id);
        self::assertSame([], $root->active());
        self::assertSame(100, $offered);
        self::assertSame(34, $registered);
        self::assertSame(66, $expired);
        $statuses = array_count_values(array_map(
            static fn(string $id): string => $root->entries()[$id]["status"],
            $entries,
        ));
        ksort($statuses);
        self::assertSame(["expired" => 66, "registered" => 34], $statuses);
        $this->oneNoticeEach($s, $section->id, $entries);
        self::assertLessThan(SectionWaitlist::MAX_EVENTS, $root->playhead());
    }

    public function testAHundredRequestLotteryIsDrawnOnceAndOffersFollowTheDraw(): void
    {
        $s = $this->fixture();
        $program = EntityId::generate()->value;
        $drawAt = $s->clock->now()->modify("+2 hours")->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z');
        [$section, $fillers, , $entries] = $this->fullSection($s, 1, new WaitlistPolicy(
            true,
            100,
            WaitlistPolicy::TIMED_OFFER,
            1,
            WaitlistPolicy::RANKED,
            [["label" => "Fictional majors", "program_ids" => [$program]]],
            WaitlistPolicy::WITHIN_LOTTERY,
            $drawAt,
        ), 100, static fn(int $i): array => $i % 4 === 0 ? ["program_id" => $program] : []);
        $this->drop($s, $fillers[0]->id, $section->id);
        self::assertSame(0, $s->waitlistOffers()->sweep(10)["offered"]);
        $s->clock->time = $s->clock->time->modify("+3 hours");
        $result = $this->checkedSweep($s, $section->id, 1);
        self::assertSame(1, $result["drawn"]);
        self::assertSame(1, $result["offered"]);
        $order = array_column($this->root($s, $section->id)->active(), "id");
        self::assertSame($order, array_column($this->root($s, $section->id)->active(), "id"));
        self::assertNotSame($entries, $order);
        $majors = array_values(array_filter(
            $entries,
            static fn(string $id, int $i): bool => $i % 4 === 0,
            ARRAY_FILTER_USE_BOTH,
        ));
        $first = array_slice($order, 0, 25);
        sort($first);
        sort($majors);
        self::assertSame($majors, $first, "The priority group was not placed first.");
        self::assertNotNull($this->root($s, $section->id)->offerFor($order[0]));
        for ($run = 0; $run < 10; $run++) {
            $s->clock->time = $s->clock->time->modify("+2 hours");
            $result = $this->checkedSweep($s, $section->id, 1);
            self::assertSame(0, $result["drawn"]);
            self::assertSame(1, $result["expired"]);
            self::assertNotNull($this->root($s, $section->id)->offerFor($order[$run + 1]));
        }
        $this->oneNoticeEach($s, $section->id, $entries);
    }

    public function testPriorityGroupsKeepTheirOrderThroughOffersAndExpiriesInALargeQueue(): void
    {
        $s = $this->fixture();
        $program = EntityId::generate()->value;
        $groups = [["program_id" => $program], ["earned_credits_milli" => 75000], []];
        [$section, $fillers, , $entries] = $this->fullSection($s, 2, new WaitlistPolicy(
            true,
            100,
            WaitlistPolicy::TIMED_OFFER,
            1,
            WaitlistPolicy::RANKED,
            [
                ["label" => "Fictional majors", "program_ids" => [$program]],
                ["label" => "Sixty credits", "minimum_earned_credits_milli" => 60000],
            ],
            WaitlistPolicy::WITHIN_FIFO,
        ), 90, static fn(int $i): array => $groups[$i % 3]);
        $expected = [];
        foreach ([0, 1, 2] as $group) {
            foreach ($entries as $i => $entry) {
                if ($i % 3 === $group) {
                    $expected[] = $entry;
                }
            }
        }
        self::assertSame($expected, array_column($this->root($s, $section->id)->active(), "id"));
        $this->drop($s, $fillers[0]->id, $section->id);
        $this->drop($s, $fillers[1]->id, $section->id);
        $offeredInOrder = [];
        for ($run = 0; $run < 40; $run++) {
            $this->checkedSweep($s, $section->id, 2);
            foreach (array_keys($this->root($s, $section->id)->offers()) as $entry) {
                $offeredInOrder[$entry] = true;
            }
            $s->clock->time = $s->clock->time->modify("+2 hours");
        }
        self::assertSame(array_slice($expected, 0, count($offeredInOrder)), array_keys($offeredInOrder));
        self::assertGreaterThan(60, count($offeredInOrder));
        $this->oneNoticeEach($s, $section->id, $entries);
    }

    public function testASectionThatFailsDuringAScheduledRunIsRetriedLaterWithoutRepeatingOthers(): void
    {
        $s = $this->fixture();
        $sections = [];
        for ($i = 0; $i < 3; $i++) {
            [$section, $fillers, , $entries] = $this->fullSection(
                $s,
                1,
                new WaitlistPolicy(true, 100, WaitlistPolicy::TIMED_OFFER, 1),
                2,
            );
            $this->drop($s, $fillers[0]->id, $section->id);
            $sections[] = [$section, $entries];
        }
        // The middle section's newest event cannot be verified during this run.
        $stream = $s->sql->one("sis_history_streams", [
            "aggregate_id" => $sections[1][0]->id->value, "stream_type" => "section_waitlist",
        ]);
        $damaged = $s->sql->rows("sis_history_events", ["stream_id" => $stream["id"]], 1)[0];
        $original = $damaged["sealed_event"];
        $s->sql->update("sis_history_events", ["sealed_event" => "damaged fictional event"], ["id" => $damaged["id"]]);
        $first = $s->waitlistOffers()->sweep(1);
        self::assertSame(2, $first["offered"]);
        self::assertSame(1, $first["unavailable"]);
        $s->sql->update("sis_history_events", ["sealed_event" => $original], ["id" => $damaged["id"]]);
        $second = $s->waitlistOffers()->sweep(1);
        self::assertSame(1, $second["offered"]);
        self::assertSame(0, $second["unavailable"]);
        foreach ($sections as [$section, $entries]) {
            $root = $this->root($s, $section->id);
            self::assertCount(1, $root->offers());
            self::assertNotNull($root->offerFor($entries[0]));
            $this->oneNoticeEach($s, $section->id, $entries);
        }
    }
}
