<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Registration\Waitlist\SectionWaitlist;
use Domain\Registration\Waitlist\WaitlistLedger;
use Domain\Registration\Waitlist\WaitlistLotteryWasDrawn;
use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use SisFixture;

/** Ranked priority groups and lotteries on section waitlists: fictional students, programs and facts only. */
final class WaitlistPriorityTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/SisFixture.php";
    }

    /** A full one-seat section, its seated filler and the ranked policy given. */
    private function fixture(WaitlistPolicy $policy, int $capacity = 1): array
    {
        $s = new SisFixture();
        $section = $s->section(capacity: $capacity);
        $fillers = [];
        for ($i = 0; $i < $capacity; $i++) {
            $fillers[] = $filler = $s->student($s->user());
            $s->service->register($filler->id, $section->id, true);
        }
        $this->policy($s, $section->id, $policy);
        return [$s, $section, $fillers];
    }

    private function policy(SisFixture $s, EntityId $section, WaitlistPolicy $policy): array
    {
        $service = $s->waitlists();
        $r = $service->reviewPolicy(
            $section,
            $policy->describe(),
            $service->policy($section)["version"],
            "Fictional priority approval.",
        );
        return $service->confirmPolicy(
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

    private function order(SisFixture $s, EntityId $section): array
    {
        return array_column($this->root($s, $section)->active(), "id");
    }

    private function refused(callable $run, string $text): void
    {
        try {
            $run();
            self::fail("The waitlist accepted a refused change.");
        } catch (ValidationException $error) {
            self::assertStringContainsString($text, json_encode($error->errors, JSON_THROW_ON_ERROR));
        }
    }

    private function rankedGroups(string $program): WaitlistPolicy
    {
        return new WaitlistPolicy(true, 50, ordering: WaitlistPolicy::RANKED, priorityGroups: [
            ["label" => "Fictional majors", "program_ids" => [$program]],
            ["label" => "Sixty credits", "minimum_earned_credits_milli" => 60000],
            ["label" => "Needed for degree", "needed_for_degree" => true],
        ], within: WaitlistPolicy::WITHIN_FIFO);
    }

    public function testEachCriterionPlacesItsRequestOnceAndRecordedFactsKeepTheOrder(): void
    {
        $program = EntityId::generate()->value;
        [$s, $section, $fillers] = $this->fixture($this->rankedGroups($program));
        $audit = EntityId::generate()->value;
        $students = [];
        $facts = [
            "none" => [],
            "few" => ["earned_credits_milli" => 30000],
            "needed" => ["needed_for_degree" => true, "degree_requirements_version_id" => $audit],
            "credits" => ["earned_credits_milli" => 75000, "needed_for_degree" => false,
                "degree_requirements_version_id" => $audit],
            "major" => ["program_id" => $program],
        ];
        $entries = [];
        foreach ($facts as $key => $known) {
            $students[$key] = $s->student($s->user());
            $s->waitlistFacts[$students[$key]->id->value] = $known;
            $entries[$key] = $this->join($s, $students[$key]->id, $section->id);
        }
        $course = $s->registration->section($section->id)->courseId->value;
        foreach ($s->waitlistFactReads as [$student, $read, $names]) {
            self::assertSame($course, $read);
            self::assertSame(["program_id", "earned_credits_milli", "needed_for_degree"], $names);
        }
        self::assertSame(
            [$entries["major"], $entries["credits"], $entries["needed"], $entries["none"], $entries["few"]],
            $this->order($s, $section->id),
        );
        $root = $this->root($s, $section->id);
        self::assertSame(2, $root->placement($entries["credits"])["group"]);
        self::assertSame(75000, $root->placement($entries["credits"])["facts"]["earned_credits_milli"]);
        self::assertSame($audit, $root->placement($entries["needed"])["facts"]["degree_requirements_version_id"]);
        $view = $s->waitlists()->view($students["needed"]->id, $section->id, true);
        self::assertSame(["rank" => 3, "of" => 4, "label" => "Needed for degree"], $view["priority_group"]);
        self::assertSame(3, $view["rank"]);
        self::assertSame(
            ["rank" => 4, "of" => 4, "label" => null],
            $s->waitlists()->view($students["few"]->id, $section->id, true)["priority_group"]
        );
        self::assertSame(["Fictional majors", "Sixty credits", "Needed for degree"], array_column(
            $s->waitlists()->policy($section->id)["policy"]["priority_groups"],
            "label",
        ));
        self::assertSame([$program], array_keys($s->waitlists()->policy($section->id)["program_labels"]));
        // Facts read later never move an accepted request; only the recorded facts decide its place.
        $s->waitlistFacts[$students["few"]->id->value] = ["program_id" => $program];
        self::assertSame($entries["major"], $this->order($s, $section->id)[0]);
        self::assertSame($entries["few"], $this->order($s, $section->id)[4]);
        $queue = $s->waitlists()->listing($section->id);
        self::assertSame(array_column($queue["items"], "entry_id"), $this->order($s, $section->id));
        self::assertSame([1, 2, 3, 4, 4], array_column(array_column($queue["items"], "priority_group"), "rank"));
        self::assertSame(0, $queue["active_before_page"]);
        // The first in policy order registers when a seat opens; later accepted requests do not jump it.
        $this->drop($s, $fillers[0]->id, $section->id);
        $this->refused(
            fn() => $s->service->register($students["none"]->id, $section->id, true),
            "Earlier accepted waitlist requests have priority",
        );
        $s->service->register($students["major"]->id, $section->id, true);
        self::assertSame("registered", $this->root($s, $section->id)->entries()[$entries["major"]]["status"]);
    }

    public function testFirstAcceptedSectionsReadNoFactsAndRecordNoPlacement(): void
    {
        $s = new SisFixture();
        $section = $s->section(capacity: 1);
        $s->service->register($s->student($s->user())->id, $section->id, true);
        $this->policy($s, $section->id, new WaitlistPolicy(true, 50));
        $first = $this->join($s, $s->student($s->user())->id, $section->id);
        $second = $this->join($s, $s->student($s->user())->id, $section->id);
        self::assertSame([], $s->waitlistFactReads);
        self::assertSame([$first, $second], $this->order($s, $section->id));
        self::assertNull($this->root($s, $section->id)->placement($first));
        self::assertArrayNotHasKey("priority", $this->root($s, $section->id)->projection());
        self::assertArrayNotHasKey("priority_group", $s->waitlists()->listing($section->id)["items"][0]);
    }

    public function testOrderingChangesOnlyWhileNoRequestWaitsAndLotteriesDrawInTheFuture(): void
    {
        $program = EntityId::generate()->value;
        [$s, $section] = $this->fixture(new WaitlistPolicy(true, 50));
        $student = $s->student($s->user());
        $this->join($s, $student->id, $section->id);
        $this->refused(
            fn() => $this->policy($s, $section->id, $this->rankedGroups($program)),
            "only while no requests",
        );
        // Other choices still change; the ordering stays first-accepted.
        $this->policy($s, $section->id, new WaitlistPolicy(true, 10));
        self::assertSame(10, $s->waitlists()->policy($section->id)["policy"]["maximum_active"]);
        $other = $s->section(capacity: 1);
        $past = $s->clock->now()->modify("-1 hour")->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z');
        $this->refused(fn() => $this->policy($s, $other->id, new WaitlistPolicy(
            true,
            50,
            ordering: WaitlistPolicy::RANKED,
            within: WaitlistPolicy::WITHIN_LOTTERY,
            lotteryDrawAt: $past,
        )), "draw time in the future");
        $ranked = $this->rankedGroups($program);
        $this->policy($s, $other->id, $ranked);
        $s->service->register($s->student($s->user())->id, $other->id, true);
        $this->join($s, $s->student($s->user())->id, $other->id);
        $limited = new WaitlistPolicy(
            true,
            5,
            ordering: WaitlistPolicy::RANKED,
            priorityGroups: $ranked->priorityGroups,
            within: WaitlistPolicy::WITHIN_FIFO
        );
        $this->policy($s, $other->id, $limited);
        self::assertSame(5, $s->waitlists()->policy($other->id)["policy"]["maximum_active"]);
        $this->refused(fn() => $this->policy($s, $other->id, new WaitlistPolicy(true, 5)), "only while no requests");
    }

    public function testALotteryDrawsOnceAtItsTimeAndOrdersEachGroupBeforeLaterRequests(): void
    {
        $program = EntityId::generate()->value;
        $s = new SisFixture();
        $drawAt = $s->clock->now()->modify("+2 hours")->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z');
        $policy = new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, 48, WaitlistPolicy::RANKED, [
            ["label" => "Fictional majors", "program_ids" => [$program]],
        ], WaitlistPolicy::WITHIN_LOTTERY, $drawAt);
        [$s, $section, [$filler]] = (function () use ($s, $policy): array {
            $section = $s->section(capacity: 1);
            $filler = $s->student($s->user());
            $s->service->register($filler->id, $section->id, true);
            $this->policy($s, $section->id, $policy);
            return [$s, $section, [$filler]];
        })();
        $students = $entries = [];
        foreach (range(0, 7) as $index) {
            $students[$index] = $student = $s->student($s->user());
            $s->waitlistFacts[$student->id->value] = $index % 2 === 0 ? ["program_id" => $program] : [];
            $entries[$index] = $this->join($s, $student->id, $section->id);
            $s->clock->time = $s->clock->time->modify("+1 minute");
        }
        // Before the draw nobody registers from the queue and no seat offer is made, even with a seat open.
        $this->drop($s, $filler->id, $section->id);
        self::assertTrue($this->root($s, $section->id)->lotteryPending());
        self::assertSame(
            ["drawn" => 0, "expired" => 0, "offered" => 0, "skipped" => 0, "closing" => 0],
            $s->transactions->run(function () use ($s, $section): array {
                $s->registration->lockSection($section->id);
                return $s->waitlistOffers()->refresh($section->id);
            }),
        );
        $guard = $s->waitlistGuard()->status($section->id, $students[0]->id);
        self::assertFalse($guard["can_register"]);
        $this->refused(
            fn() => $s->service->register($students[0]->id, $section->id, true),
            "lottery has not been drawn",
        );
        $outsider = $s->student($s->user());
        $this->refused(fn() => $s->service->register($outsider->id, $section->id, true), "lottery has not been drawn");
        self::assertSame(
            ["draw_at" => $drawAt, "drawn" => false, "timezone" => $s->clock->now()->getTimezone()->getName()],
            $s->waitlists()->view($students[0]->id, $section->id, true)["lottery"]
        );
        // A request after the draw time joins its group's end in accepted order, even before the draw is recorded.
        $s->clock->time = $s->clock->time->modify("+3 hours");
        $late = $s->student($s->user());
        $s->waitlistFacts[$late->id->value] = ["program_id" => $program];
        $lateEntry = $this->join($s, $late->id, $section->id);
        $sweep = $s->waitlistOffers()->sweep(10);
        self::assertSame(1, $sweep["drawn"]);
        self::assertSame(1, $sweep["offered"]);
        self::assertSame(0, $s->waitlistOffers()->sweep(10)["drawn"]);
        $root = $this->root($s, $section->id);
        self::assertTrue($root->lotteryDrawn());
        $events = $s->waitlistLedger();
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $draws = [];
        $cursor = null;
        do {
            $page = $history->page(new StreamReference(
                new \Domain\Registration\Waitlist\WaitlistId($section->id->value),
                "section_waitlist",
            ), $cursor, 100);
            foreach ($page->events as $stored) {
                if ($stored->event instanceof WaitlistLotteryWasDrawn) {
                    $draws[] = $stored;
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        self::assertCount(1, $draws);
        $draw = $draws[0]->event->payload();
        self::assertSame("0000000000000000WA1T0FFERS", $draws[0]->context->actor->value);
        self::assertNotNull($draws[0]->context->reason);
        $pool = $entries;
        sort($pool);
        $drawn = $draw["drawn_entry_ids"];
        $sortedDrawn = $drawn;
        sort($sortedDrawn);
        self::assertSame($pool, $sortedDrawn);
        self::assertNotContains($lateEntry, $drawn);
        self::assertSame($drawn, SectionWaitlist::drawOrder($draw["seed"], $entries));
        $majors = array_values(array_filter($drawn, static fn(string $id): bool =>
            in_array($id, [$entries[0], $entries[2], $entries[4], $entries[6]], true)));
        $others = array_values(array_diff($drawn, $majors));
        self::assertSame([...$majors, $lateEntry, ...$others], array_column($root->active(), "id"));
        self::assertNotNull($root->offerFor($majors[0]));
        $replayed = SectionWaitlist::reconstituteFromEventStream(
            \EventStoreFixture::framework($s->connection->queryBuilder())->getAggregateHistoryFor(
                new \Domain\Registration\Waitlist\WaitlistId($section->id->value),
            ),
        );
        self::assertSame($root->projection(), $replayed->projection());
        unset($events);
    }

    public function testOffersAndTheCapacityAwareHoldFollowRankedOrder(): void
    {
        $program = EntityId::generate()->value;
        [$s, $section, $fillers] = $this->fixture(new WaitlistPolicy(
            true,
            50,
            WaitlistPolicy::TIMED_OFFER,
            48,
            WaitlistPolicy::RANKED,
            [["label" => "Fictional majors", "program_ids" => [$program]]],
            WaitlistPolicy::WITHIN_FIFO,
        ), 2);
        $early = $s->student($s->user());
        $earlyEntry = $this->join($s, $early->id, $section->id);
        $major = $s->student($s->user());
        $s->waitlistFacts[$major->id->value] = ["program_id" => $program];
        $majorEntry = $this->join($s, $major->id, $section->id);
        self::assertSame([$majorEntry, $earlyEntry], $this->order($s, $section->id));
        $this->drop($s, $fillers[0]->id, $section->id);
        self::assertSame(1, $s->waitlistOffers()->sweep(10)["offered"]);
        self::assertNotNull($this->root($s, $section->id)->offerFor($majorEntry));
        // A second seat opens before the next run: the earliest request without an offer may take it.
        $this->drop($s, $fillers[1]->id, $section->id);
        $outsider = $s->student($s->user());
        $this->refused(
            fn() => $s->service->register($outsider->id, $section->id, true),
            "Earlier accepted waitlist requests have priority",
        );
        $s->service->register($early->id, $section->id, true);
        $s->service->register($major->id, $section->id, true);
        $root = $this->root($s, $section->id);
        self::assertSame("registered", $root->entries()[$earlyEntry]["status"]);
        self::assertSame("registered", $root->entries()[$majorEntry]["status"]);
    }

    public function testAStaffBypassUnderRankedOrderRecordsTheRankedEarlierRequests(): void
    {
        $program = EntityId::generate()->value;
        [$s, $section, [$filler]] = $this->fixture($this->rankedGroups($program));
        $first = $s->student($s->user());
        $s->waitlistFacts[$first->id->value] = ["program_id" => $program];
        $later = $s->student($s->user());
        $firstEntry = $this->join($s, $later->id, $section->id);
        $majorEntry = $this->join($s, $first->id, $section->id);
        self::assertSame([$majorEntry, $firstEntry], $this->order($s, $section->id));
        $this->drop($s, $filler->id, $section->id);
        $bypasses = $s->waitlistBypasses();
        $r = $bypasses->review($later->id, $section->id, new EntityId($firstEntry), "Fictional reviewed exception.");
        self::assertSame(1, $r["earlier_requests"]);
        self::assertTrue($r["can_confirm"]);
        $bypasses->confirm(new \Domain\Registration\Waitlist\WaitlistBypass(
            $section->id,
            new EntityId($r["student_id"]),
            new EntityId($r["person_id"]),
            new EntityId($r["entry_id"]),
            new EntityId($r["operation_id"]),
            $r["version"],
            $r["assessment_revision"],
            $r["reason"],
            $r["review_token"],
        ));
        $replayed = SectionWaitlist::reconstituteFromEventStream(
            \EventStoreFixture::framework($s->connection->queryBuilder())->getAggregateHistoryFor(
                new \Domain\Registration\Waitlist\WaitlistId($section->id->value),
            ),
        );
        self::assertSame($this->root($s, $section->id)->projection(), $replayed->projection());
        $root = $this->root($s, $section->id);
        self::assertSame("registered", $root->entries()[$firstEntry]["status"]);
        self::assertSame([$majorEntry], array_column($root->active(), "id"));
        self::assertSame(1, $root->bypasses()[0]["earlier_requests"]);
    }

    public function testATamperedPlacementOrDrawIsRefusedOnReplay(): void
    {
        $program = EntityId::generate()->value;
        $policy = WaitlistPolicy::from($this->rankedGroups($program)->describe());
        self::assertSame(4, $policy->place(["program_id" => null, "earned_credits_milli" => null,
            "needed_for_degree" => null, "degree_requirements_version_id" => null]));
        $this->expectException(CorruptHistoryException::class);
        SectionWaitlist::validateLottery([
            "operation_id" => EntityId::generate()->value,
            "policy_position" => 1,
            "lottery_draw_at" => "2026-08-10T17:00:00Z",
            "seed" => "not-a-seed",
            "drawn_entry_ids" => [],
            "intent" => str_repeat("a", 64),
        ]);
    }
}
