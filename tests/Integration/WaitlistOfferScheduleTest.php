<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Registration\Waitlist\SectionWaitlist;
use Domain\Registration\Waitlist\WaitlistLedger;
use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use SisFixture;
use Tests\Support\WorkflowRecoveryFixture;

/**
 * The scheduled offer run selects sections by the plain scheduling facts stored with each waitlist state, and the
 * every-section pass verifies and corrects them. Fictional students, sections and deadlines only. The cases run on
 * SQLite and, with explicit native qualification opt-in, on a disposable native database.
 */
final class WaitlistOfferScheduleTest extends TestCase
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

    private function fixture(): SisFixture
    {
        if (getenv("ETSIS_WORKFLOW_NATIVE_QUALIFICATION") !== "1") {
            return new SisFixture();
        }
        require_once dirname(__DIR__) . "/Support/WorkflowRecoveryFixture.php";
        $this->native = new WorkflowRecoveryFixture();
        return $this->native->sis;
    }

    /** @return array{0:\Domain\Registration\Section,1:list<\Domain\Student\Student>,2:list<string>} */
    private function full(SisFixture $s, WaitlistPolicy $policy, int $capacity = 1, int $waiting = 2): array
    {
        $section = $s->section(capacity: $capacity);
        $fillers = [];
        for ($i = 0; $i < $capacity; $i++) {
            $fillers[] = $filler = $s->student($s->user());
            $s->service->register($filler->id, $section->id, true);
        }
        $service = $s->waitlists();
        $r = $service->reviewPolicy(
            $section->id,
            $policy->describe(),
            $service->policy($section->id)["version"],
            "Fictional offer schedule.",
        );
        $service->confirmPolicy(
            $section->id,
            new EntityId($r["operation_id"]),
            $r["policy"],
            $r["version"],
            $r["reason"],
            $r["review_token"],
        );
        $entries = [];
        for ($i = 0; $i < $waiting; $i++) {
            $student = $s->student($s->user());
            $r = $service->review($student->id, $section->id, "requested", true, null);
            $entries[] = $service->confirm(
                $student->id,
                $section->id,
                new EntityId($r["operation_id"]),
                $r["action"],
                true,
                $r["revision"],
                $r["review_token"],
                $r["reason"],
            )["entry_id"];
        }
        return [$section, $fillers, $entries];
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

    /** @return array{0:string|null,1:int|null,2:int|null} */
    private function facts(SisFixture $s, EntityId $section): array
    {
        $row = $s->sql->one("sis_waitlist_state", ["section_id" => $section->value]);
        return [
            $row["next_due_at"],
            $row["timed_offers"] === null ? null : (int) $row["timed_offers"],
            $row["held_offers"] === null ? null : (int) $row["held_offers"],
        ];
    }

    private function root(SisFixture $s, EntityId $section): SectionWaitlist
    {
        return $s->waitlistLedger()->load($section, WaitlistLedger::budget());
    }

    private static function utc(\DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z');
    }

    public function testScheduleFactsFollowEveryWaitlistChange(): void
    {
        $s = $this->fixture();
        [$section, $fillers, $entries] = $this->full($s, new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, 2));
        self::assertSame([SectionWaitlist::NOTHING_DUE, 1, 0], $this->facts($s, $section->id));
        $this->drop($s, $fillers[0]->id, $section->id);
        self::assertSame(1, $s->waitlistOffers()->sweep(10)["offered"]);
        $deadline = $this->root($s, $section->id)->offerFor($entries[0])["expires_at"];
        self::assertSame([$deadline, 1, 1], $this->facts($s, $section->id));
        $s->clock->time = $s->clock->time->modify("+3 hours");
        $run = $s->waitlistOffers()->sweep(10);
        self::assertSame([1, 1], [$run["expired"], $run["offered"]]);
        $next = $this->root($s, $section->id)->offerFor($entries[1])["expires_at"];
        self::assertGreaterThan($deadline, $next);
        self::assertSame([$next, 1, 1], $this->facts($s, $section->id));
        $s->service->register(
            new EntityId($this->root($s, $section->id)->entries()[$entries[1]]["student_id"]),
            $section->id,
            true,
        );
        self::assertSame([SectionWaitlist::NOTHING_DUE, 1, 0], $this->facts($s, $section->id));

        [$plain] = $this->full($s, new WaitlistPolicy(true, 50));
        self::assertSame([SectionWaitlist::NOTHING_DUE, 0, 0], $this->facts($s, $plain->id));
    }

    public function testTheScheduledRunReplaysOnlySectionsWithWorkDue(): void
    {
        $s = $this->fixture();
        $timed = new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, 2);
        [$full] = $this->full($s, $timed);
        [$freed, $freedFillers, $freedEntries] = $this->full($s, $timed);
        [$oldest, $oldestFillers] = $this->full($s, new WaitlistPolicy(true, 50));
        $this->drop($s, $oldestFillers[0]->id, $oldest->id);
        $this->drop($s, $freedFillers[0]->id, $freed->id);
        $offers = $s->waitlistOffers();
        // Only the timed section with a free seat has work: the full one and the first-come one have none.
        $run = $offers->sweep(10);
        self::assertSame([1, 1], [$run["sections"], $run["offered"]]);
        self::assertNotNull($this->root($s, $freed->id)->offerFor($freedEntries[0]));
        // The offer now holds that seat, so nothing is replayed until its deadline passes.
        self::assertSame(0, $offers->sweep(10)["sections"]);
        $s->clock->time = $s->clock->time->modify("+3 hours");
        $run = $offers->sweep(10);
        self::assertSame([1, 1, 1], [$run["sections"], $run["expired"], $run["offered"]]);
        self::assertNotNull($this->root($s, $freed->id)->offerFor($freedEntries[1]));
        // The every-section pass still verifies all three and records nothing new.
        $history = \EventStoreFixture::historyDigest($s->sql);
        $all = $offers->sweep(10, everySection: true);
        self::assertSame([3, 0, 0], [$all["sections"], $all["offered"], $all["expired"]]);
        self::assertSame($history, \EventStoreFixture::historyDigest($s->sql));
        self::assertSame([SectionWaitlist::NOTHING_DUE, 1, 0], $this->facts($s, $full->id));
    }

    public function testALotteryIsSelectedOnlyOnceItsDrawTimeArrives(): void
    {
        $s = $this->fixture();
        $draw = self::utc($s->clock->now()->modify("+2 hours"));
        [$section] = $this->full($s, new WaitlistPolicy(
            true,
            50,
            WaitlistPolicy::TIMED_OFFER,
            2,
            WaitlistPolicy::RANKED,
            [["label" => "Fictional majors", "program_ids" => [EntityId::generate()->value]]],
            WaitlistPolicy::WITHIN_LOTTERY,
            $draw,
        ));
        self::assertSame([$draw, 1, 0], $this->facts($s, $section->id));
        self::assertSame(0, $s->waitlistOffers()->sweep(10)["sections"]);
        $s->clock->time = $s->clock->time->modify("+3 hours");
        $run = $s->waitlistOffers()->sweep(10);
        self::assertSame([1, 1], [$run["sections"], $run["drawn"]]);
        self::assertSame([SectionWaitlist::NOTHING_DUE, 1, 0], $this->facts($s, $section->id));
        self::assertSame(0, $s->waitlistOffers()->sweep(10)["sections"]);
    }

    public function testUnrecordedFactsAreCheckedAndRecordedByTheNextRun(): void
    {
        $s = $this->fixture();
        [$section] = $this->full($s, new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, 2));
        // A state saved before the facts existed.
        $s->sql->update(
            "sis_waitlist_state",
            ["next_due_at" => null, "timed_offers" => null, "held_offers" => null],
            ["section_id" => $section->id->value],
        );
        $history = \EventStoreFixture::historyDigest($s->sql);
        $run = $s->waitlistOffers()->sweep(10);
        self::assertSame([1, 0], [$run["sections"], $run["offered"]]);
        self::assertSame($history, \EventStoreFixture::historyDigest($s->sql));
        self::assertSame([SectionWaitlist::NOTHING_DUE, 1, 0], $this->facts($s, $section->id));
        self::assertSame(0, $s->waitlistOffers()->sweep(10)["sections"]);
    }

    public function testWrongFactsAreCorrectedByTheEverySectionPass(): void
    {
        $s = $this->fixture();
        [$section, $fillers, $entries] = $this->full($s, new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, 2));
        $this->drop($s, $fillers[0]->id, $section->id);
        $s->waitlistOffers()->sweep(10);
        $s->clock->time = $s->clock->time->modify("+3 hours");
        // Damaged facts hide the lapsed offer from the minute run.
        $s->sql->update(
            "sis_waitlist_state",
            ["next_due_at" => SectionWaitlist::NOTHING_DUE],
            ["section_id" => $section->id->value],
        );
        self::assertSame(0, $s->waitlistOffers()->sweep(10)["sections"]);
        $all = $s->waitlistOffers()->sweep(10, everySection: true);
        self::assertSame([1, 1, 1], [$all["sections"], $all["expired"], $all["offered"]]);
        $root = $this->root($s, $section->id);
        self::assertNotNull($root->offerFor($entries[1]));
        self::assertSame([$root->offerFor($entries[1])["expires_at"], 1, 1], $this->facts($s, $section->id));
        // Facts that are wrong but describe no change are corrected without recording history.
        $s->sql->update("sis_waitlist_state", ["held_offers" => 0], ["section_id" => $section->id->value]);
        $history = \EventStoreFixture::historyDigest($s->sql);
        self::assertSame(1, $s->waitlistOffers()->sweep(10, everySection: true)["sections"]);
        self::assertSame($history, \EventStoreFixture::historyDigest($s->sql));
        self::assertSame(1, $this->facts($s, $section->id)[2]);
    }
}
