<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Registration\Waitlist\SectionWaitlist;
use Domain\Registration\Waitlist\TermOfferWindows;
use Domain\Registration\Waitlist\WaitlistLedger;
use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\Registration\Waitlist\WaitlistId;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use SisFixture;

/** Per-term waitlist seat offer windows: fictional terms, sections, students and deadlines only. */
final class WaitlistOfferWindowTest extends TestCase
{
    private const array STEPS = [
        ["offer_hours" => 48],
        ["offer_hours" => 24, "starts_at" => "2026-08-12T00:00:00Z"],
        ["offer_hours" => 4, "starts_at" => "2026-08-20T00:00:00Z"],
    ];

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/SisFixture.php";
    }

    /** A full one-seat section with a timed-offer policy, one waiting student and a seat opened by a drop. */
    private function fixture(WaitlistPolicy $policy): array
    {
        $s = new SisFixture();
        $section = $s->section(capacity: 1);
        $filler = $s->student($s->user());
        $s->service->register($filler->id, $section->id, true);
        $this->policy($s, $section->id, $policy);
        $student = $s->student($s->user());
        $entry = $this->request($s, $student->id, $section->id);
        $r = $s->drops->review($filler->id, $section->id);
        $s->drops->commit(
            $filler->id,
            $section->id,
            new EntityId($r["enrollment_id"]),
            $r["version"],
            new EntityId($r["operation_id"]),
            $r["revision"],
            $r["effective_on"],
        );
        return [$s, $section, $student, $entry];
    }

    private function termPolicy(): WaitlistPolicy
    {
        return new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, offerWindow: WaitlistPolicy::TERM_WINDOW);
    }

    private function policy(SisFixture $s, EntityId $section, WaitlistPolicy $policy): void
    {
        $service = $s->waitlists();
        $r = $service->reviewPolicy(
            $section,
            $policy->describe(),
            $service->policy($section)["version"],
            "Fictional offer window approval.",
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

    private function request(SisFixture $s, EntityId $student, EntityId $section): string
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

    private function publish(SisFixture $s, array $steps, string $reason = "Fictional term offer windows."): array
    {
        $windows = $s->offerWindows();
        $review = $windows->review($s->term, $steps, $windows->show($s->term)["version"], $reason);
        $windows->publish($s->term, $review["review_token"]);
        return $windows->published($s->term, $review["review_token"]) + ["review" => $review];
    }

    private function root(SisFixture $s, EntityId $section): SectionWaitlist
    {
        return $s->waitlistLedger()->load($section, WaitlistLedger::budget());
    }

    private function closes(SisFixture $s): string
    {
        return $s->registration->window($s->term)->dates->end->setTimezone(new \DateTimeZone("UTC"))
            ->format('Y-m-d\TH:i:s\Z');
    }

    public function testTermPublicationsAreReviewedVersionedAndReadBack(): void
    {
        $s = new SisFixture();
        $windows = $s->offerWindows();
        $empty = $windows->show($s->term);
        self::assertFalse($empty["published"]);
        self::assertNull($empty["definition"]);
        $first = $this->publish($s, self::STEPS);
        self::assertSame(1, $first["version"]);
        self::assertSame(self::STEPS, $first["definition"]["steps"]);
        self::assertSame("2026FA", $first["definition"]["term_code"]);
        $events = count($s->sql->rows("sis_history_events"));
        // Retrying the same confirmation repeats nothing.
        $windows->publish($s->term, $first["review"]["review_token"]);
        self::assertCount($events, $s->sql->rows("sis_history_events"));
        $current = $windows->show($s->term);
        self::assertSame(["step" => 1, "offer_hours" => 48, "starts_at" => null], $current["current_step"]);
        $second = $this->publish($s, [["offer_hours" => 12]], "Fictional shorter windows.");
        self::assertSame(2, $second["version"]);
        $receipt = $windows->receipt($s->term, new EntityId($first["publication_id"]), true);
        self::assertSame(self::STEPS, $receipt["definition"]["steps"]);
        self::assertSame($second["publication_id"], $receipt["current"]["publication_id"]);
        $page = $windows->page($s->term);
        self::assertSame([1, 2], array_column($page["items"], "version"));
        self::assertSame("Fictional shorter windows.", $page["items"][1]["reason"]);
        // A stale review is refused rather than overwriting the later publication.
        $this->expectException(ConcurrentModificationException::class);
        $windows->review($s->term, self::STEPS, 1, "Fictional stale review.");
    }

    public function testInvalidStepsAndMissingPermissionAreRefused(): void
    {
        $s = new SisFixture();
        $windows = $s->offerWindows();
        foreach (
            [
                [],
                [["offer_hours" => 0]],
                [["offer_hours" => 337]],
                [["offer_hours" => 48, "starts_at" => "2026-08-12T00:00:00Z"]],
                [["offer_hours" => 48], ["offer_hours" => 24]],
                [["offer_hours" => 48], ["offer_hours" => 24, "starts_at" => "2026-08-12T00:00:00Z"],
                    ["offer_hours" => 4, "starts_at" => "2026-08-12T00:00:00Z"]],
                array_fill(0, 6, ["offer_hours" => 1]),
            ] as $steps
        ) {
            try {
                $windows->review($s->term, $steps, 0, "Fictional invalid steps.");
                self::fail("Invalid offer window steps were accepted.");
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
        $review = $windows->review($s->term, self::STEPS, 0, "Fictional term offer windows.");
        $s->access->staff = false;
        $s->access->grants = ["sis:registration:waitlist", "sis:registration:manage"];
        foreach (
            [
                fn() => $windows->show($s->term),
                fn() => $windows->review($s->term, self::STEPS, 0, "Fictional refused review."),
                fn() => $windows->publish($s->term, $review["review_token"]),
            ] as $call
        ) {
            try {
                $call();
                self::fail("Offer windows were available without the catalog duty.");
            } catch (AccessDeniedException) {
                self::assertTrue(true);
            }
        }
        $s->access->staff = true;
        self::assertFalse($windows->show($s->term)["published"]);
    }

    public function testATermSectionIssuesNoOffersUntilTheTermPublishesThenFollowsTheCurrentStep(): void
    {
        [$s, $section, , $entry] = $this->fixture($this->termPolicy());
        $offers = $s->waitlistOffers();
        self::assertSame(0, $offers->sweep(10)["offered"]);
        self::assertSame(["source" => "term", "published" => false], array_intersect_key(
            $s->waitlists()->policy($section->id)["offer_window"],
            ["source" => true, "published" => true],
        ));
        $published = $this->publish($s, self::STEPS);
        // Two days later the second step governs new offers.
        $s->clock->time = new DateTimeImmutable("2026-08-13T10:00:00-07:00");
        self::assertSame(1, $offers->sweep(10)["offered"]);
        $offer = $this->root($s, $section->id)->offerFor($entry);
        self::assertSame(24, $offer["offer_hours"]);
        self::assertSame(SectionWaitlist::offerDeadline($s->clock->now(), 24), $offer["expires_at"]);
        $recorded = $this->recordedOffer($s, $entry);
        // Stored payloads keep keys in canonical order; compare the recorded values.
        self::assertEquals(
            ["source" => "term", "publication_id" => $published["publication_id"], "step" => 2],
            $recorded["window"],
        );
        $view = $s->waitlists()->policy($section->id)["offer_window"];
        self::assertSame([2, 24, true], [$view["step"], $view["offer_hours"], $view["published"]]);
        // A later publication governs only later offers; the issued deadline is unchanged.
        $this->publish($s, [["offer_hours" => 2]], "Fictional shorter windows.");
        self::assertSame($offer, $this->root($s, $section->id)->offerFor($entry));
    }

    public function testSectionHoursStayExplicitAndRecordTheirSource(): void
    {
        [$s, $section, , $entry] = $this->fixture(new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, 72));
        $this->publish($s, [["offer_hours" => 2]]);
        self::assertSame(1, $s->waitlistOffers()->sweep(10)["offered"]);
        self::assertSame(72, $this->root($s, $section->id)->offerFor($entry)["offer_hours"]);
        self::assertSame(["source" => "section"], $this->recordedOffer($s, $entry)["window"]);
        self::assertEquals(
            ["enabled" => true, "maximum_active" => 50, "ordering" => "accepted_fifo",
                "allocation" => "timed_offer", "offer_hours" => 72],
            $s->waitlists()->policy($section->id)["policy"],
        );
    }

    public function testDeadlinesNeverOutliveRegistrationAndClosingRegistrationIssuesNoOffer(): void
    {
        [$s, $section, , $entry] = $this->fixture($this->termPolicy());
        $this->publish($s, [["offer_hours" => 48]]);
        $closes = new DateTimeImmutable($this->closes($s));
        // Thirty minutes of registration remain: no offer, counted as closing.
        $s->clock->time = $closes->modify("-30 minutes");
        $result = $s->waitlistOffers()->sweep(10);
        self::assertSame([0, 1], [$result["offered"], $result["closing"]]);
        self::assertNull($this->root($s, $section->id)->offerFor($entry));
        // Ten hours remain: the offer is capped at the close of registration.
        $s->clock->time = $closes->modify("-10 hours");
        self::assertSame(1, $s->waitlistOffers()->sweep(10)["offered"]);
        $offer = $this->root($s, $section->id)->offerFor($entry);
        self::assertSame($this->closes($s), $offer["expires_at"]);
        self::assertSame(48, $offer["offer_hours"]);
        self::assertSame($this->closes($s), $this->recordedOffer($s, $entry)["window"]["closes_at"]);
    }

    public function testReplayAcceptsOffersRecordedBeforeWindowsAndRefusesForgedWindows(): void
    {
        [$s, $section, , $entry] = $this->fixture(new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, 48));
        $root = $this->root($s, $section->id);
        $row = $root->entries()[$entry];
        $base = [
            "action" => "offered",
            "entry_id" => $entry,
            "student_id" => $row["student_id"],
            "person_id" => $row["person_id"],
            "policy_position" => $row["policy_position"],
            "expires_at" => SectionWaitlist::offerDeadline($s->clock->now(), 48),
            "offer_hours" => 48,
        ];
        // A forged term source under a section-hours policy is refused and records nothing.
        $history = \EventStoreFixture::historyDigest($s->sql);
        $forged = EntityId::generate();
        try {
            $s->transactions->run(fn() => $s->waitlistLedger()->appendOffer($section->id, $root, [
                "operation_id" => $forged->value,
                "window" => ["source" => "term", "publication_id" => EntityId::generate()->value, "step" => 1],
            ] + $base, new EventContext(
                $s->access->actor,
                $s->clock->now(),
                $forged,
                reason: "Fictional forged window.",
            )));
            self::fail("A forged offer window was accepted.");
        } catch (\Throwable $error) {
            self::assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $error);
        }
        self::assertSame($history, \EventStoreFixture::historyDigest($s->sql));
        // An offer recorded the way earlier releases did (no window) still replays.
        $operation = EntityId::generate();
        $root = $this->root($s, $section->id);
        $s->transactions->run(fn() => $s->waitlistLedger()->appendOffer($section->id, $root, [
            "operation_id" => $operation->value,
        ] + $base, new EventContext(
            $s->access->actor,
            $s->clock->now(),
            $operation,
            reason: "Fictional earlier offer.",
        )));
        self::assertSame(48, $this->root($s, $section->id)->offerFor($entry)["offer_hours"]);
        self::assertSame(0, $s->waitlistOffers()->sweep(10)["offered"]);
    }

    public function testStepsSelectByRecordedInstant(): void
    {
        $definition = TermOfferWindows::definition([
            "term_id" => EntityId::generate()->value,
            "term_code" => "FICTIONAL",
            "timezone" => "UTC",
            "steps" => self::STEPS,
        ]);
        foreach (
            [
                ["2026-08-11T23:59:59Z", 1, 48],
                ["2026-08-12T00:00:00Z", 2, 24],
                ["2026-08-19T23:59:59Z", 2, 24],
                ["2026-08-20T00:00:00Z", 3, 4],
            ] as [$at, $step, $hours]
        ) {
            $chosen = TermOfferWindows::stepAt($definition, new DateTimeImmutable($at));
            self::assertSame([$step, $hours], [$chosen["step"], $chosen["offer_hours"]]);
        }
    }

    /** The newest recorded "offered" payload for this request, read through the verified journal. */
    private function recordedOffer(SisFixture $s, string $entry): array
    {
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $found = null;
        foreach ($s->sql->rows("sis_history_streams", ["stream_type" => "section_waitlist"]) as $streamRow) {
            $stream = new StreamReference(new WaitlistId($streamRow["aggregate_id"]), "section_waitlist");
            $cursor = null;
            do {
                $page = $history->page($stream, $cursor, 50);
                foreach ($page->events as $stored) {
                    $payload = $stored->event->payload();
                    if (($payload["entry_id"] ?? null) === $entry && ($payload["action"] ?? null) === "offered") {
                        $found = $payload;
                    }
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
        }
        self::assertIsArray($found);
        return $found;
    }
}
