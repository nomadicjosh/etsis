<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Registration\Waitlist\SectionWaitlist;
use Domain\Registration\Waitlist\WaitlistLedger;
use Domain\Registration\Waitlist\WaitlistOfferService;
use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Restriction;
use PHPUnit\Framework\TestCase;
use SisFixture;

/** Timed waitlist seat offers: fictional students, sections and deadlines only. */
final class WaitlistOfferTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/SisFixture.php";
    }

    /** A full one-seat section with a timed-offer policy and two waiting students. */
    private function fixture(int $hours = 48, int $waiting = 2): array
    {
        $s = new SisFixture();
        $section = $s->section(capacity: 1);
        $filler = $s->student($s->user());
        $s->service->register($filler->id, $section->id, true);
        $this->policy($s, $section->id, new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, $hours));
        $students = $entries = [];
        for ($i = 0; $i < $waiting; $i++) {
            $students[] = $student = $s->student($s->user());
            $entries[] = $this->change($s, $student->id, $section->id, "requested")["entry_id"];
        }
        return [$s, $section, $filler, $students, $entries];
    }

    private function policy(SisFixture $s, EntityId $section, WaitlistPolicy $policy): array
    {
        $service = $s->waitlists();
        $r = $service->reviewPolicy(
            $section,
            $policy->describe(),
            $service->policy($section)["version"],
            "Fictional timed offer approval.",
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

    private function change(
        SisFixture $s,
        EntityId $student,
        EntityId $section,
        string $action,
        ?string $entry = null,
    ): array {
        $service = $s->waitlists();
        $r = $service->review($student, $section, $action, true, $entry === null ? null : new EntityId($entry));
        return $service->confirm(
            $student,
            $section,
            new EntityId($r["operation_id"]),
            $r["action"],
            true,
            $r["revision"],
            $r["review_token"],
            $r["reason"],
        );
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

    private function refused(callable $run, string $class = ValidationException::class): void
    {
        try {
            $run();
            self::fail("The waitlist allowed a seat held by an open offer.");
        } catch (\Throwable $error) {
            self::assertInstanceOf($class, $error);
        }
    }

    public function testAnOpenedSeatIsOfferedToTheOldestRequestAndHeldUntilItsDeadline(): void
    {
        [$s, $section, $filler, [$first, $second], [$entry]] = $this->fixture();
        $offers = $s->waitlistOffers();
        // A full section with nothing due is not replayed by the scheduled run; the hourly pass verifies it.
        self::assertSame(["sections" => 0, "drawn" => 0, "expired" => 0, "offered" => 0, "skipped" => 0,
            "closing" => 0, "unavailable" => 0,
            "more" => false], $offers->sweep(10));
        self::assertSame(1, $offers->sweep(10, everySection: true)["sections"]);
        $this->drop($s, $filler->id, $section->id);
        $result = $offers->sweep(10);
        self::assertSame(1, $result["offered"]);
        $deadline = SectionWaitlist::offerDeadline($s->clock->now(), 48);
        self::assertSame(
            $s->clock->now()->setTimezone(new \DateTimeZone("UTC"))->modify("+48 hours")->format("Y-m-d\TH:i:s\Z"),
            $deadline,
        );
        $view = $s->waitlists()->view($first->id, $section->id, true);
        self::assertSame(["expires_at" => $deadline, "open" => true,
            "timezone" => $s->clock->now()->getTimezone()->getName()], $view["offer"]);
        $other = $s->waitlists()->view($second->id, $section->id, true);
        self::assertArrayNotHasKey("offer", $other);
        self::assertSame(1, $other["seats_held"]);
        $outsider = $s->student($s->user());
        $this->refused(fn() => $s->service->register($second->id, $section->id, true));
        $this->refused(fn() => $s->service->register($outsider->id, $section->id, true));
        $enrollment = $s->service->register($first->id, $section->id, true);
        self::assertSame($first->id->value, $enrollment->studentId->value);
        $root = $this->root($s, $section->id);
        self::assertSame([], $root->offers());
        self::assertSame("registered", $root->entries()[$entry]["status"]);
        self::assertSame(0, $offers->sweep(10)["offered"]);
    }

    public function testAnOpenOfferHoldsOnlyItsOwnSeatAndOtherSeatsFollowAcceptedOrder(): void
    {
        $s = new SisFixture();
        $section = $s->section(capacity: 4);
        $fillers = [];
        for ($i = 0; $i < 4; $i++) {
            $fillers[] = $filler = $s->student($s->user());
            $s->service->register($filler->id, $section->id, true);
        }
        $this->policy($s, $section->id, new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, 48));
        $waiting = $entries = [];
        foreach (["a", "b", "c"] as $key) {
            $waiting[$key] = $s->student($s->user());
            $entries[$key] = $this->change($s, $waiting[$key]->id, $section->id, "requested")["entry_id"];
        }
        $offers = $s->waitlistOffers();
        $this->drop($s, $fillers[0]->id, $section->id);
        self::assertSame(1, $offers->sweep(10)["offered"]);
        // A second seat opens before the next scheduled run: it is not held by the open offer.
        $this->drop($s, $fillers[1]->id, $section->id);
        $guard = $s->waitlistGuard();
        $outsider = $s->student($s->user());
        $statuses = $guard->statuses($section->id, [$waiting["b"]->id, $waiting["c"]->id, $outsider->id]);
        self::assertTrue($statuses[$waiting["b"]->id->value]["can_register"]);
        self::assertFalse($statuses[$waiting["c"]->id->value]["can_register"]);
        self::assertFalse($statuses[$outsider->id->value]["can_register"]);
        self::assertTrue($s->waitlists()->view($waiting["b"]->id, $section->id, true)["next_in_line"]);
        self::assertFalse($s->waitlists()->view($waiting["c"]->id, $section->id, true)["next_in_line"]);
        $this->refused(fn() => $s->service->register($outsider->id, $section->id, true));
        $this->refused(fn() => $s->service->register($waiting["c"]->id, $section->id, true));
        $s->service->register($waiting["b"]->id, $section->id, true);
        // The only open seat is held again: the next request waits for the offer to end.
        $this->refused(fn() => $s->service->register($waiting["c"]->id, $section->id, true));
        $this->drop($s, $fillers[2]->id, $section->id);
        $s->service->register($waiting["c"]->id, $section->id, true);
        // No request without an offer waits, so a seat beyond the held one is open to anyone.
        $this->drop($s, $fillers[3]->id, $section->id);
        self::assertTrue($guard->status($section->id, $outsider->id)["can_register"]);
        $s->service->register($outsider->id, $section->id, true);
        $late = $s->student($s->user());
        self::assertFalse($guard->status($section->id, $late->id)["can_register"]);
        try {
            $s->service->register($late->id, $section->id, true);
            self::fail("A seat held by an open offer was taken.");
        } catch (ValidationException $error) {
            self::assertStringContainsString("Every open seat is held", json_encode($error->errors));
        }
        $s->service->register($waiting["a"]->id, $section->id, true);
        $root = $this->root($s, $section->id);
        self::assertSame([], $root->offers());
        foreach ($entries as $entry) {
            self::assertSame("registered", $root->entries()[$entry]["status"]);
        }
        self::assertSame(4, $s->registration->sectionCount($section->id));
    }

    public function testIneligibleRequestsAreSkippedWithoutLosingTheirPlace(): void
    {
        [$s, $section, $filler, [$first, $second], [$blocked, $next]] = $this->fixture();
        new \Infrastructure\Persistence\Repository\SqlRestrictionRepository($s->sql)->add(new Restriction(
            EntityId::generate(),
            $first->personId,
            "NOREG",
            100,
            new DateRange(new DateTimeImmutable("2026-01-01")),
            true,
        ));
        $this->drop($s, $filler->id, $section->id);
        $before = $s->sql->rows("sis_history_events");
        $result = $s->waitlistOffers()->sweep(10);
        self::assertSame(1, $result["skipped"]);
        self::assertSame(1, $result["offered"]);
        self::assertCount(count($before) + 1, $s->sql->rows("sis_history_events"));
        $root = $this->root($s, $section->id);
        self::assertNull($root->offerFor($blocked));
        self::assertNotNull($root->offerFor($next));
        self::assertSame([$blocked, $next], array_column($root->active(), "id"));
        $enrollment = $s->service->register($second->id, $section->id, true);
        self::assertSame($second->id->value, $enrollment->studentId->value);
        self::assertSame("active", $this->root($s, $section->id)->entries()[$blocked]["status"]);
    }

    public function testDecliningAnOfferPassesTheSeatToTheNextRequestInTheSameDecision(): void
    {
        [$s, $section, $filler, [$first, $second], [$entry, $next]] = $this->fixture();
        $this->drop($s, $filler->id, $section->id);
        $s->waitlistOffers()->sweep(10);
        $this->change($s, $first->id, $section->id, "cancelled", $entry);
        $root = $this->root($s, $section->id);
        self::assertSame("cancelled", $root->entries()[$entry]["status"]);
        self::assertNull($root->offerFor($entry));
        self::assertNotNull($root->offerFor($next));
        $notice = $s->sql->one("sis_registration_updates", ["entry_id" => $entry]);
        self::assertSame("cancelled", $notice["status"]);
        self::assertSame("offered", $s->sql->one("sis_registration_updates", ["entry_id" => $next])["status"]);
        self::assertSame($second->id->value, $s->service->register($second->id, $section->id, true)->studentId->value);
    }

    public function testAnExpiredOfferIsRefusedLazilyThenRecordedOnceAndPassedOn(): void
    {
        [$s, $section, $filler, [$first, $second], [$entry, $next]] = $this->fixture(hours: 2);
        $this->drop($s, $filler->id, $section->id);
        $offers = $s->waitlistOffers();
        $offers->sweep(10);
        $s->clock->time = $s->clock->time->modify("+2 hours");
        $view = $s->waitlists()->view($first->id, $section->id, true);
        self::assertFalse($view["offer"]["open"]);
        self::assertSame(0, $this->root($s, $section->id)->heldForOthers(null, $s->clock->now()));
        $before = $s->sql->rows("sis_history_events");
        $this->refused(fn() => $s->service->register($first->id, $section->id, true));
        self::assertSame($before, $s->sql->rows("sis_history_events"));
        $result = $offers->sweep(10);
        self::assertSame(1, $result["expired"]);
        self::assertSame(1, $result["offered"]);
        $root = $this->root($s, $section->id);
        self::assertSame("expired", $root->entries()[$entry]["status"]);
        self::assertNotNull($root->offerFor($next));
        self::assertSame("expired", $s->sql->one("sis_registration_updates", ["entry_id" => $entry])["status"]);
        $history = \EventStoreFixture::historyDigest($s->sql);
        // The new offer holds the only seat, so the next scheduled run has nothing to replay here.
        self::assertSame(["sections" => 0, "drawn" => 0, "expired" => 0, "offered" => 0, "skipped" => 0,
            "closing" => 0, "unavailable" => 0,
            "more" => false], $offers->sweep(10));
        self::assertSame(["sections" => 1, "drawn" => 0, "expired" => 0, "offered" => 0, "skipped" => 0,
            "closing" => 0, "unavailable" => 0,
            "more" => false], $offers->sweep(10, everySection: true));
        self::assertSame($history, \EventStoreFixture::historyDigest($s->sql));
        $replayed = SectionWaitlist::reconstituteFromEventStream(
            \EventStoreFixture::framework($s->connection->queryBuilder())->getAggregateHistoryFor(
                new \Domain\Registration\Waitlist\WaitlistId($section->id->value),
            ),
        );
        self::assertSame($root->projection(), $replayed->projection());
        $stream = $s->sql->one("sis_history_streams", [
            "aggregate_id" => $section->id->value, "stream_type" => "section_waitlist",
        ]);
        $latest = \EventStoreFixture::history($s->connection->queryBuilder())->latest(
            new \Domain\Shared\EventSourcing\StreamReference(
                new \Domain\Registration\Waitlist\WaitlistId($section->id->value),
                "section_waitlist",
            ),
        );
        self::assertNotNull($stream);
        self::assertSame(WaitlistOfferService::SYSTEM_ACTOR, $latest->context->actor->value);
        self::assertSame($second->id->value, $s->service->register($second->id, $section->id, true)->studentId->value);
    }

    public function testAStaleConcurrentOfferIsRefusedAndRepeatedRefreshesNeverDoubleOffer(): void
    {
        [$s, $section, $filler, , [$entry, $next]] = $this->fixture();
        $this->drop($s, $filler->id, $section->id);
        $stale = $this->root($s, $section->id);
        $offers = $s->waitlistOffers();
        $s->transactions->run(function () use ($s, $section, $offers): void {
            $s->registration->lockSection($section->id);
            self::assertSame(1, $offers->refresh($section->id)["offered"]);
            self::assertSame(0, $offers->refresh($section->id)["offered"]);
        });
        $history = \EventStoreFixture::historyDigest($s->sql);
        $entryRow = $stale->entries()[$next];
        $operation = EntityId::generate();
        $this->refused(
            fn() => $s->transactions->run(fn() => $s->waitlistLedger()->appendOffer($section->id, $stale, [
            "operation_id" => $operation->value,
            "action" => "offered",
            "entry_id" => $next,
            "student_id" => $entryRow["student_id"],
            "person_id" => $entryRow["person_id"],
            "policy_position" => $entryRow["policy_position"],
            "expires_at" => SectionWaitlist::offerDeadline($s->clock->now(), 48),
            "offer_hours" => 48,
            ], new EventContext($s->access->actor, $s->clock->now(), $operation, reason: "Fictional stale offer."))),
            ConcurrentModificationException::class
        );
        self::assertSame($history, \EventStoreFixture::historyDigest($s->sql));
        $fresh = $this->root($s, $section->id);
        self::assertCount(1, $fresh->offers());
        self::assertNotNull($fresh->offerFor($entry));
    }

    public function testTheScheduledSweepIsBoundedAndStaffIssueNeedsBothDuties(): void
    {
        [$s, $section, $filler] = $this->fixture();
        $other = $s->section(capacity: 1);
        $this->policy($s, $other->id, new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, 48));
        $s->service->register($s->student($s->user())->id, $other->id, true);
        $this->change($s, $s->student($s->user())->id, $other->id, "requested");
        $this->drop($s, $filler->id, $section->id);
        $first = $s->waitlistOffers()->sweep(1, 1, everySection: true);
        self::assertSame(1, $first["sections"]);
        self::assertTrue($first["more"]);
        $s->access->staff = false;
        $s->access->grants = ["sis:registration:waitlist"];
        $this->refused(fn() => $s->waitlistOffers()->issue($section->id), AccessDeniedException::class);
        $s->access->grants[] = "sis:registration:manage";
        $result = $s->waitlistOffers()->issue($section->id);
        self::assertSame(0, $result["expired"]);
        self::assertCount(1, $this->root($s, $section->id)->offers());
        self::assertNotNull($s->sql->one("sis_audit", ["action" => "waitlist.offers_issued"]));
    }

    public function testStaffBypassStillRegistersALaterRequestUnderATimedPolicy(): void
    {
        [$s, $section, $filler, $students, $entries] = $this->fixture(waiting: 3);
        $this->drop($s, $filler->id, $section->id);
        $service = $s->waitlistBypasses();
        $r = $service->review($students[1]->id, $section->id, new EntityId($entries[1]), "Fictional priority reason");
        self::assertTrue($r["can_confirm"]);
        $result = $service->confirm(new \Domain\Registration\Waitlist\WaitlistBypass(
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
        self::assertSame($entries[1], $result["entry_id"]);
        self::assertSame(0, $s->waitlistOffers()->sweep(10)["offered"]);
        self::assertSame([], $this->root($s, $section->id)->offers());
    }

    public function testOfferNoticesReplaceTheirRequestNoticeWithoutQueuedBodies(): void
    {
        [$s, $section, $filler, [$first], [$entry]] = $this->fixture();
        $this->drop($s, $filler->id, $section->id);
        $s->waitlistOffers()->sweep(10);
        $notice = $s->sql->one("sis_registration_updates", ["entry_id" => $entry]);
        self::assertSame("offered", $notice["status"]);
        $s->service->register($first->id, $section->id, true);
        $rows = $s->sql->rows("sis_registration_updates", ["entry_id" => $entry]);
        self::assertCount(1, $rows);
        self::assertSame($notice["id"], $rows[0]["id"]);
        self::assertSame("registered", $rows[0]["status"]);
        self::assertNull($rows[0]["read_at"]);
        $name = $s->admissions->person($first->personId);
        foreach ($s->sql->rows("sis_notification_emails") as $job) {
            $serialized = json_encode($job, JSON_THROW_ON_ERROR);
            self::assertStringNotContainsString("offered", $serialized);
            self::assertStringNotContainsString("Timed waitlist", $serialized);
            self::assertStringNotContainsString($name->email ?? "fictional-missing-email", $serialized);
        }
    }

    public function testPoliciesValidateOfferWindowsAndKeepOlderPoliciesUnchanged(): void
    {
        self::assertSame(
            [
                "enabled" => true,
                "maximum_active" => 5,
                "ordering" => "accepted_fifo",
                "allocation" => "oldest_may_register",
            ],
            new WaitlistPolicy(true, 5)->describe(),
        );
        $timed = new WaitlistPolicy(true, 5, WaitlistPolicy::TIMED_OFFER, 48)->describe();
        self::assertSame(48, WaitlistPolicy::from($timed)
            ->offerHours);
        $invalid = [[WaitlistPolicy::TIMED_OFFER, 0], [WaitlistPolicy::TIMED_OFFER, 337], [WaitlistPolicy::OLDEST, 48]];
        foreach ($invalid as [$a, $h]) {
            $this->refused(fn() => new WaitlistPolicy(true, 5, $a, $h));
        }
    }
}
