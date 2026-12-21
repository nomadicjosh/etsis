<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Exception\AccessDeniedException;
use Domain\AcademicRecord\ValueObject\AcademicDateKind;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SisFixture;

final class AcademicCompletionTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/SisFixture.php";
    }

    private function fixture(bool $post = true): array
    {
        $f = new SisFixture();
        $f->gradeScale([
            [
                "code" => "A",
                "min_score_milli" => 90000,
                "max_score_milli" => 100000,
                "points_milli" => 4000,
                "passes" => true,
                "counts_gpa" => true,
            ],
            [
                "code" => "B",
                "min_score_milli" => 0,
                "max_score_milli" => 89999,
                "points_milli" => 3000,
                "passes" => true,
                "counts_gpa" => true,
            ],
        ]);
        $student = $f->student()->id;
        $section = $f->section(faculty: $f->access->actor)->id;
        $enrollment = $f->service->register($student, $section)->id;
        $choices = $f->academicCredits()->choices($student, $section, $enrollment);
        if ($post) {
            $review = $f
                ->academicCredits()
                ->review($student, $section, $enrollment, new EntityId($choices["items"][0]["id"]), 0);
            $f->academicCredits()->commit($student, $section, $review["review_token"]);
        }
        $credit = new EntityId(
            $f->sql->one("sis_academic_credits", ["source_id" => $enrollment->value])["id"],
        );
        return [$f, $student, $section, $enrollment, $credit, $choices];
    }

    public function testDateIsReviewedAndRecordedWithoutChangingAwardsFinanceOrEarlierEvents(): void
    {
        [$f, $student, $section, $enrollment, $credit] = $this->fixture();
        $facts = $f->sql->one("sis_academic_credits", ["id" => $credit->value]);
        $events = $f->sql->rows("sis_history_events");
        $finance = $f->financialEvents();
        $service = $f->academicDates();
        $review = $service->review(
            $student,
            $section,
            $enrollment,
            "2026-07-15",
            1,
            "Fictional verified prior completion.",
        );
        self::assertNull($review["previous_completed_on"]);
        self::assertSame($events, $f->sql->rows("sis_history_events"));
        $receipt = $service->commit($student, $section, $review["review_token"]);
        self::assertSame(3, $receipt["last_version"]);
        self::assertSame("2026-07-15", $f->academicCredits()->auditFacts($credit, $student)["completed_on"]);
        self::assertSame(
            "2026-07-15",
            $f->academicCredits()->evaluationFacts($credit, $student, new HistoryReadBudget())[
                "completed_on"
            ],
        );
        $after = $f->sql->one("sis_academic_credits", ["id" => $credit->value]);
        self::assertEquals(array_replace($facts, ["version" => 2]), $after);
        self::assertSame($finance, $f->financialEvents());
        foreach ($events as $event) {
            self::assertSame($event, $f->sql->one("sis_history_events", ["id" => $event["id"]]));
        }
        $history = $f->academicCredits()->history($student, $section, $enrollment);
        self::assertSame("completion_recorded", $history["items"][2]["action"]);
        self::assertSame("2026-07-15", $history["items"][2]["completed_on"]);
        self::assertStringNotContainsString("Fictional verified", json_encode($history, JSON_THROW_ON_ERROR));
    }

    public function testOriginalRetryDoesNotUndoACorrectionOrClearEvenAfterExpiry(): void
    {
        [$f, $student, $section, $enrollment, $credit] = $this->fixture();
        $s = $f->academicDates();
        $first = $s->review($student, $section, $enrollment, "2026-08-01", 1, "Fictional first date.");
        $receipt = $s->commit($student, $section, $first["review_token"]);
        $next = $s->review($student, $section, $enrollment, "2026-08-02", 2, "Fictional corrected source.");
        $s->commit($student, $section, $next["review_token"]);
        $clear = $s->review($student, $section, $enrollment, null, 3, "Fictional source date withdrawn.");
        $s->commit($student, $section, $clear["review_token"]);
        $events = $f->sql->rows("sis_history_events");
        $f->clock->time = $f->clock->time->modify("+1 day");
        self::assertSame($receipt, $s->commit($student, $section, $first["review_token"]));
        self::assertSame($events, $f->sql->rows("sis_history_events"));
        self::assertNull($f->academicCredits()->auditFacts($credit, $student)["completed_on"]);
    }

    public function testGradeCorrectionKeepsActualCompletionDateAndStalesAnEarlierDateReview(): void
    {
        [$f, $student, $section, $enrollment, $credit, $choices] = $this->fixture();
        $s = $f->academicDates();
        $initial = $s->review($student, $section, $enrollment, "2026-08-01", 1, "Fictional completion.");
        $s->commit($student, $section, $initial["review_token"]);
        $pending = $s->review(
            $student,
            $section,
            $enrollment,
            "2026-08-02",
            2,
            "Fictional competing correction.",
        );
        $grade = $f
            ->academicCredits()
            ->review(
                $student,
                $section,
                $enrollment,
                new EntityId($choices["items"][1]["id"]),
                2,
                reason: "Fictional grade correction.",
            );
        $f->academicCredits()->commit($student, $section, $grade["review_token"]);
        self::assertSame("2026-08-01", $f->academicCredits()->auditFacts($credit, $student)["completed_on"]);
        $events = $f->sql->rows("sis_history_events");
        try {
            $s->commit($student, $section, $pending["review_token"]);
            self::fail("A stale date review changed a later grade decision.");
        } catch (ConcurrentModificationException) {
            self::assertSame($events, $f->sql->rows("sis_history_events"));
        }
    }

    public function testInvalidDatesReasonsAndUnchangedDatesWriteNothing(): void
    {
        [$f, $student, $section, $enrollment] = $this->fixture();
        $events = $f->sql->rows("sis_history_events");
        $cases = [
                ["2026-02-30", "Reason"],
                ["2026-08-11", "Reason"],
                ["2026-8-1", "Reason"],
                ["2026-08-01", ""],
                [null, "Reason"],
                ["2026-08-01\0", "Reason"],
        ];
        foreach ($cases as [$date, $reason]) {
            try {
                $f->academicDates()->review($student, $section, $enrollment, $date, 1, $reason);
                self::fail("Invalid completion input accepted.");
            } catch (ValidationException) {
                self::assertSame($events, $f->sql->rows("sis_history_events"));
            }
        }
    }

    public function testUnconfirmedExpiredReviewRollsBackItsEventReceiptAndProjection(): void
    {
        [$f, $student, $section, $enrollment, $credit] = $this->fixture();
        $s = $f->academicDates();
        $r = $s->review($student, $section, $enrollment, "2026-08-01", 1, "Fictional expired review.");
        $events = $f->sql->rows("sis_history_events");
        $receipts = $f->sql->rows("sis_history_operations");
        $f->clock->time = $f->clock->time->modify("+21 minutes");
        try {
            $s->commit($student, $section, $r["review_token"]);
            self::fail("Expired review accepted.");
        } catch (ConcurrentModificationException) {
            self::assertSame($events, $f->sql->rows("sis_history_events"));
            self::assertSame($receipts, $f->sql->rows("sis_history_operations"));
            self::assertNull($f->academicCredits()->auditFacts($credit, $student)["completed_on"]);
        }
    }

    public function testPendingAttemptCannotBeMarkedCompletedByEnteringADate(): void
    {
        [$f, $student, $section, $enrollment] = $this->fixture(false);
        $this->expectException(ValidationException::class);
        $f->academicDates()->review(
            $student,
            $section,
            $enrollment,
            "2026-08-01",
            0,
            "Fictional unsupported completion.",
        );
    }

    public function testPermissionScopeAndActorAreRequiredAgainAtConfirmation(): void
    {
        [$f, $student, $section, $enrollment] = $this->fixture();
        $s = $f->academicDates();
        $r = $s->review($student, $section, $enrollment, "2026-08-01", 1, "Fictional scoped date.");
        $f->access->staff = false;
        $f->access->grants = ["sis:gradebook:manage", "sis:student:read"];
        try {
            $s->commit($student, $section, $r["review_token"]);
            self::fail("Ordinary faculty changed a completion date.");
        } catch (AccessDeniedException) {
            self::assertTrue(true);
        }
        $f->access->grants = ["sis:gradebook:amend", "sis:student:read"];
        $f->access->actor = $f->user();
        $this->expectException(AccessDeniedException::class);
        $s->commit($student, $section, $r["review_token"]);
    }
    public function testAuditFailureOrRevokedAuthorityRollsBackTheWholeCompletionDecision(): void
    {
        foreach (["audit", "revoked"] as $failure) {
            [$f, $student, $section, $enrollment, $credit] = $this->fixture();
            $audit = new class ($f, $failure) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(private SisFixture $f, private string $failure)
                {
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if ($this->failure === "audit") {
                        throw new RuntimeException("Fictional audit failure.");
                    }
                    $this->f->access->staff = false;
                    $this->f->access->grants = [];
                }
                public function forSubject(EntityId $subject): array
                {
                    return [];
                }
            };
            $s = $f->academicDates($audit);
            $r = $s->review($student, $section, $enrollment, "2026-08-01", 1, "Fictional atomic correction.");
            $events = $f->sql->rows("sis_history_events");
            $receipts = $f->sql->rows("sis_history_operations");
            try {
                $s->commit($student, $section, $r["review_token"]);
                self::fail("A failed atomic decision committed.");
            } catch (AccessDeniedException | RuntimeException) {
                self::assertSame($events, $f->sql->rows("sis_history_events"));
                self::assertSame($receipts, $f->sql->rows("sis_history_operations"));
                self::assertNull($f->academicCredits()->auditFacts($credit, $student)["completed_on"]);
            }
        }
    }
    public function testReplayRejectsACompletionEventWhosePriorDateDisagreesWithTheRetainedFact(): void
    {
        [$f, $student, $section, $enrollment] = $this->fixture();
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $f->transactions->run(function () use ($f, $student, $section, $enrollment): void {
            $repository = new \Infrastructure\Persistence\Repository\SqlAcademicCreditRepository($f->sql);
            $repository->lockStudent($student);
            $repository->lockSection($section);
            [$id, $root] = $f->academicCredits()->decisionRecord($student, $section, $enrollment);
            $event = \Domain\AcademicRecord\Event\AcademicCompletionWasRecorded::occur(
                new \Domain\AcademicRecord\ValueObject\AcademicCreditId($id->value),
                [
                    "decision_id" => EntityId::generate()->value,
                    "previous_decision_id" => $root->decision(),
                    "previous_completed_on" => "2026-07-01",
                    "completed_on" => "2026-08-01",
                ],
                ["__aggregate_type" => "academic_credit"],
            )->withPlayhead($root->playhead() + 1);
            $root->acceptHistorical($event);
        });
    }
    public function testChangedEnrollmentScopeCannotAuthorizeADateAgainstAnotherStudentsOrSectionsRow(): void
    {
        foreach (["student_id", "section_id"] as $field) {
            [$f, $student, $section, $enrollment] = $this->fixture();
            $replacement = $field === "student_id" ? $f->student()->id : $f->section()->id;
            $f->sql->update("sis_enrollments", [$field => $replacement->value], ["id" => $enrollment->value]);
            $events = $f->sql->rows("sis_history_events");
            try {
                $f->academicDates()->review(
                    $student,
                    $section,
                    $enrollment,
                    "2026-08-01",
                    1,
                    "Fictional corrupted scope.",
                );
                self::fail("Changed enrollment scope was accepted.");
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertSame($events, $f->sql->rows("sis_history_events"));
            }
        }
    }
    public function testSourcePeriodUsesTheSharedDateWorkflowWithoutChangingCompletionGradeOrMoney(): void
    {
        [$f, $student, $section, $enrollment, $credit] = $this->fixture();
        $kind = \Domain\AcademicRecord\ValueObject\AcademicDateKind::Period;
        $service = $f->academicDates();
        $c = $service->review($student, $section, $enrollment, "2026-08-02", 1, "Fictional completion.");
        $service->commit($student, $section, $c["review_token"]);
        $before = $f->sql->one("sis_academic_credits", ["id" => $credit->value]);
        $events = $f->sql->rows("sis_history_events");
        $money = $f->financialEvents();
        $r = $service->review(
            $student,
            $section,
            $enrollment,
            "2026-01-12",
            2,
            "Fictional private source period.",
            kind: $kind,
        );
        self::assertNull($r["previous_academic_on"]);
        self::assertSame($events, $f->sql->rows("sis_history_events"));
        $receipt = $service->commit($student, $section, $r["review_token"], kind: $kind);
        $facts = $f->academicCredits()->auditFacts($credit, $student);
        self::assertSame("2026-01-12", $facts["academic_on"]);
        self::assertSame("2026-08-02", $facts["completed_on"]);
        self::assertSame(
            "2026-01-12",
            $f->academicCredits()->evaluationFacts($credit, $student, new HistoryReadBudget())["academic_on"],
        );
        self::assertEquals(
            array_replace($before, ["version" => 3]),
            $f->sql->one("sis_academic_credits", ["id" => $credit->value]),
        );
        self::assertSame($money, $f->financialEvents());
        foreach ($events as $event) {
            self::assertSame($event, $f->sql->one("sis_history_events", ["id" => $event["id"]]));
        }
        $history = $f->academicCredits()->history($student, $section, $enrollment);
        self::assertSame("period_recorded", end($history["items"])["action"]);
        self::assertSame("2026-01-12", end($history["items"])["academic_on"]);
        self::assertStringNotContainsString(
            "Fictional private source period.",
            json_encode($history, JSON_THROW_ON_ERROR),
        );
        self::assertSame($receipt, $service->commit($student, $section, $r["review_token"], kind: $kind));
    }
    public function testPeriodCorrectionsAndExplicitClearsPreserveTheOriginalRetryAfterLaterDecisions(): void
    {
        [$f, $student, $section, $enrollment, $credit] = $this->fixture();
        $kind = \Domain\AcademicRecord\ValueObject\AcademicDateKind::Period;
        $service = $f->academicDates();
        $one = $service->review(
            $student,
            $section,
            $enrollment,
            "2026-01-12",
            1,
            "Fictional source date.",
            kind: $kind,
        );
        $receipt = $service->commit($student, $section, $one["review_token"], kind: $kind);
        $two = $service->review(
            $student,
            $section,
            $enrollment,
            "2026-02-02",
            2,
            "Fictional corrected source date.",
            kind: $kind,
        );
        $service->commit($student, $section, $two["review_token"], kind: $kind);
        $clear = $service->review(
            $student,
            $section,
            $enrollment,
            null,
            3,
            "Fictional source evidence withdrawn.",
            kind: $kind,
        );
        $service->commit($student, $section, $clear["review_token"], kind: $kind);
        $f->clock->time = $f->clock->time->modify("+1 day");
        self::assertSame($receipt, $service->commit($student, $section, $one["review_token"], kind: $kind));
        self::assertNull($f->academicCredits()->auditFacts($credit, $student)["academic_on"]);
        self::assertSame(4, $f->sql->one("sis_academic_credits", ["id" => $credit->value])["version"]);
    }
    public function testDateKindsCannotReuseEachOthersTokensOrContradictRecordedChronology(): void
    {
        [$f, $student, $section, $enrollment] = $this->fixture();
        $kind = \Domain\AcademicRecord\ValueObject\AcademicDateKind::Period;
        $service = $f->academicDates();
        $p = $service->review(
            $student,
            $section,
            $enrollment,
            "2026-07-01",
            1,
            "Fictional source date.",
            kind: $kind,
        );
        $events = $f->sql->rows("sis_history_events");
        try {
            $service->commit($student, $section, $p["review_token"]);
            self::fail("Period token used as a completion token.");
        } catch (ValidationException) {
            self::assertSame($events, $f->sql->rows("sis_history_events"));
        }
        $service->commit($student, $section, $p["review_token"], kind: $kind);
        try {
            $service->review(
                $student,
                $section,
                $enrollment,
                "2026-06-30",
                2,
                "Invalid completion before source period.",
            );
            self::fail("Contradictory completion accepted.");
        } catch (ValidationException) {
            self::assertTrue(true);
        }
        $c = $service->review($student, $section, $enrollment, "2026-08-01", 2, "Fictional completion.");
        $service->commit($student, $section, $c["review_token"]);
        try {
            $service->review(
                $student,
                $section,
                $enrollment,
                "2026-08-02",
                3,
                "Invalid source start after completion.",
                kind: $kind,
            );
            self::fail("Contradictory period accepted.");
        } catch (ValidationException) {
            self::assertTrue(true);
        }
        try {
            $service->commit($student, $section, $c["review_token"], kind: $kind);
            self::fail("Completion token used as a period token.");
        } catch (ValidationException) {
            self::assertTrue(true);
        }
    }
    public function testPendingRecordsExpiredReviewsAndRevokedAuthorityCannotRecordSourceChronology(): void
    {
        $kind = \Domain\AcademicRecord\ValueObject\AcademicDateKind::Period;
        [$f, $student, $section, $enrollment] = $this->fixture(false);
        try {
            $f->academicDates()->review(
                $student,
                $section,
                $enrollment,
                "2026-01-01",
                0,
                "Fictional source date.",
                kind: $kind,
            );
            self::fail("Ungraded attempt accepted a source date.");
        } catch (ValidationException) {
            self::assertTrue(true);
        }
        [$f, $student, $section, $enrollment] = $this->fixture();
        $service = $f->academicDates();
        $r = $service->review(
            $student,
            $section,
            $enrollment,
            "2026-01-01",
            1,
            "Fictional source date.",
            kind: $kind,
        );
        $f->clock->time = $f->clock->time->modify("+21 minutes");
        $events = $f->sql->rows("sis_history_events");
        $receipts = $f->sql->rows("sis_history_operations");
        try {
            $service->commit($student, $section, $r["review_token"], kind: $kind);
            self::fail("Expired period review accepted.");
        } catch (ConcurrentModificationException) {
            self::assertSame($events, $f->sql->rows("sis_history_events"));
            self::assertSame($receipts, $f->sql->rows("sis_history_operations"));
        }
        $f->access->staff = false;
        $f->access->grants = ["sis:student:read"];
        try {
            $service->commit($student, $section, $r["review_token"], kind: $kind);
            self::fail("Lost authority accepted.");
        } catch (AccessDeniedException) {
            self::assertSame($events, $f->sql->rows("sis_history_events"));
        }
    }

    public function testCombinedChronologyIsOneAtomicReviewWithSeparateRetainedFacts(): void
    {
        [$f, $student, $section, $enrollment, $credit] = $this->fixture();
        $before = $f->sql->one("sis_academic_credits", ["id" => $credit->value]);
        $registration = $f->sql->one("sis_enrollments", ["id" => $enrollment->value]);
        $events = $f->sql->rows("sis_history_events");
        $money = $f->financialEvents();
        $service = $f->academicDates();
        $review = $service->reviewChronology(
            $student,
            $section,
            $enrollment,
            "2026-01-12",
            "2026-06-12",
            1,
            "Fictional institutional source records.",
        );
        self::assertSame($events, $f->sql->rows("sis_history_events"));
        $receipt = $service->commitChronology($student, $section, $review["review_token"]);
        self::assertCount(2, $receipt["event_ids"]);
        self::assertSame($receipt["first_version"] + 1, $receipt["last_version"]);
        $facts = $f->academicCredits()->evaluationFacts($credit, $student, new HistoryReadBudget());
        self::assertSame("2026-01-12", $facts["academic_on"]);
        self::assertSame("2026-06-12", $facts["completed_on"]);
        self::assertSame(
            array_replace($before, ["version" => 3]),
            $f->sql->one("sis_academic_credits", ["id" => $credit->value]),
        );
        self::assertSame($registration, $f->sql->one("sis_enrollments", ["id" => $enrollment->value]));
        self::assertSame($money, $f->financialEvents());
        foreach ($events as $event) {
            self::assertSame($event, $f->sql->one("sis_history_events", ["id" => $event["id"]]));
        }
        $history = $f->academicCredits()->history($student, $section, $enrollment);
        self::assertSame(
            ["period_recorded", "completion_recorded"],
            array_column(array_slice($history["items"], -2), "action"),
        );
        self::assertStringNotContainsString(
            "Fictional institutional source",
            json_encode($history, JSON_THROW_ON_ERROR),
        );
    }

    public function testBothDatesCanMoveBeyondTheOldIntervalAndUnchangedFieldsDoNotProduceEvents(): void
    {
        [$f, $student, $section, $enrollment, $credit] = $this->fixture();
        $service = $f->academicDates();
        $version = 1;
        $cases = [
            ["2026-01-12", "2026-02-12", ["academic_on", "completed_on"]],
            ["2026-04-12", "2026-05-12", ["completed_on", "academic_on"]],
            ["2025-09-12", "2025-10-12", ["academic_on", "completed_on"]],
            [null, null, ["academic_on", "completed_on"]],
            ["2026-01-12", null, ["academic_on"]],
        ];
        foreach ($cases as [$start, $end, $changes]) {
            $review = $service->reviewChronology(
                $student,
                $section,
                $enrollment,
                $start,
                $end,
                $version,
                "Fictional corrected interval.",
            );
            self::assertSame($changes, $review["changes"]);
            $receipt = $service->commitChronology($student, $section, $review["review_token"]);
            self::assertCount(count($changes), $receipt["event_ids"]);
            $version += count($changes);
            self::assertSame(
                $version,
                (int) $f->sql->one("sis_academic_credits", ["id" => $credit->value])["version"],
            );
            $facts = $f->academicCredits()->auditFacts($credit, $student);
            self::assertSame($start, $facts["academic_on"]);
            self::assertSame($end, $facts["completed_on"]);
        }
    }

    public function testCombinedOriginalRetryPreservesLaterDatesEvenAfterExpiry(): void
    {
        [$f, $student, $section, $enrollment, $credit] = $this->fixture();
        $service = $f->academicDates();
        $first = $service->reviewChronology(
            $student,
            $section,
            $enrollment,
            "2026-01-12",
            "2026-06-12",
            1,
            "Fictional first interval.",
        );
        $receipt = $service->commitChronology($student, $section, $first["review_token"]);
        $next = $service->reviewChronology(
            $student,
            $section,
            $enrollment,
            "2026-02-12",
            "2026-07-12",
            3,
            "Fictional later interval.",
        );
        $service->commitChronology($student, $section, $next["review_token"]);
        $events = $f->sql->rows("sis_history_events");
        $f->clock->time = $f->clock->time->modify("+21 minutes");
        self::assertSame($receipt, $service->commitChronology($student, $section, $first["review_token"]));
        self::assertSame($events, $f->sql->rows("sis_history_events"));
        $facts = $f->academicCredits()->auditFacts($credit, $student);
        self::assertSame("2026-02-12", $facts["academic_on"]);
        self::assertSame("2026-07-12", $facts["completed_on"]);
    }

    public function testCombinedReviewRejectsContradictoryOrUnchangedDatesWithoutRecordingFacts(): void
    {
        [$f, $student, $section, $enrollment] = $this->fixture();
        $events = $f->sql->rows("sis_history_events");
        $cases = [["2026-07-12", "2026-01-12"], [null, null], ["2026-02-30", null], [null, "2027-01-01"]];
        foreach ($cases as [$start, $end]) {
            try {
                $f->academicDates()->reviewChronology(
                    $student,
                    $section,
                    $enrollment,
                    $start,
                    $end,
                    1,
                    "Fictional invalid source.",
                );
                self::fail("Invalid or unchanged chronology was accepted.");
            } catch (ValidationException) {
                self::assertSame($events, $f->sql->rows("sis_history_events"));
            }
        }
    }

    public function testCombinedExpiredOrStaleReviewCannotPartiallyChangeEitherDate(): void
    {
        foreach (["expired", "stale"] as $failure) {
            [$f, $student, $section, $enrollment, $credit] = $this->fixture();
            $service = $f->academicDates();
            $review = $service->reviewChronology(
                $student,
                $section,
                $enrollment,
                "2026-01-12",
                "2026-06-12",
                1,
                "Fictional pending interval.",
            );
            if ($failure === "expired") {
                $f->clock->time = $f->clock->time->modify("+21 minutes");
            } else {
                $other = $service->review(
                    $student,
                    $section,
                    $enrollment,
                    "2026-07-12",
                    1,
                    "Fictional competing date.",
                );
                $service->commit($student, $section, $other["review_token"]);
            }
            $events = $f->sql->rows("sis_history_events");
            $receipts = $f->sql->rows("sis_history_operations");
            $before = $f->sql->one("sis_academic_credits", ["id" => $credit->value]);
            try {
                $service->commitChronology($student, $section, $review["review_token"]);
                self::fail("An expired or stale interval was accepted.");
            } catch (ConcurrentModificationException) {
                self::assertSame($events, $f->sql->rows("sis_history_events"));
                self::assertSame($receipts, $f->sql->rows("sis_history_operations"));
                self::assertSame($before, $f->sql->one("sis_academic_credits", ["id" => $credit->value]));
            }
        }
    }

    public function testCombinedAuditFailureAuthorityLossAndCompletionExpiryRollBackBothEvents(): void
    {
        foreach (["audit", "authority", "expiry"] as $failure) {
            [$f, $student, $section, $enrollment, $credit] = $this->fixture();
            $audit = new class ($f, $failure) implements \Domain\Audit\Repository\AuditTrail {
                public int $calls = 0;
                public function __construct(private SisFixture $f, private string $failure)
                {
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if (++$this->calls !== 2) {
                        return;
                    }
                    if ($this->failure === "audit") {
                        throw new RuntimeException("Fictional second audit failure.");
                    }
                    if ($this->failure === "expiry") {
                        $this->f->clock->time = $this->f->clock->time->modify("+21 minutes");
                    } else {
                        $this->f->access->staff = false;
                        $this->f->access->grants = [];
                    }
                }
                public function forSubject(EntityId $subject): array
                {
                    return [];
                }
            };
            $service = $f->academicDates($audit);
            $review = $service->reviewChronology(
                $student,
                $section,
                $enrollment,
                "2026-01-12",
                "2026-06-12",
                1,
                "Fictional atomic dates.",
            );
            $events = $f->sql->rows("sis_history_events");
            $receipts = $f->sql->rows("sis_history_operations");
            $before = $f->sql->one("sis_academic_credits", ["id" => $credit->value]);
            try {
                $service->commitChronology($student, $section, $review["review_token"]);
                self::fail("An interrupted combined correction was accepted.");
            } catch (RuntimeException | AccessDeniedException | ConcurrentModificationException) {
                self::assertSame(2, $audit->calls);
                self::assertSame($events, $f->sql->rows("sis_history_events"));
                self::assertSame($receipts, $f->sql->rows("sis_history_operations"));
                self::assertSame($before, $f->sql->one("sis_academic_credits", ["id" => $credit->value]));
            }
        }
    }

    public function testCombinedProofCannotBeUsedForAnotherActorStudentSectionOrSingleDateCommand(): void
    {
        [$f, $student, $section, $enrollment] = $this->fixture();
        $service = $f->academicDates();
        $review = $service->reviewChronology(
            $student,
            $section,
            $enrollment,
            "2026-01-12",
            "2026-06-12",
            1,
            "Fictional private interval.",
        );
        $events = $f->sql->rows("sis_history_events");
        $cases = [[EntityId::generate(), $section], [$student, EntityId::generate()], [$student, $section]];
        foreach ($cases as [$wrongStudent, $wrongSection]) {
            try {
                if ($wrongStudent === $student && $wrongSection === $section) {
                    $service->commit($student, $section, $review["review_token"]);
                } else {
                    $service->commitChronology($wrongStudent, $wrongSection, $review["review_token"]);
                }
                self::fail("A differently scoped confirmation was accepted.");
            } catch (ValidationException) {
                self::assertSame($events, $f->sql->rows("sis_history_events"));
            }
        }
        $f->access->actor = EntityId::generate();
        $this->expectException(AccessDeniedException::class);
        $service->commitChronology($student, $section, $review["review_token"]);
    }
    public function testEarlierSingleDateConfirmationKeepsItsOriginalOperationFingerprint(): void
    {
        [$f, $student, $section, $enrollment, $credit] = $this->fixture();
        $service = $f->academicDates();
        $review = $service->review(
            $student,
            $section,
            $enrollment,
            "2026-08-01",
            1,
            "Fictional earlier single-date confirmation."
        );
        $earlier = json_decode($f->dropCipher->open($review["review_token"]), true, flags: JSON_THROW_ON_ERROR);
        unset(
            $earlier["changes"],
            $earlier["following_decision_id"],
            $earlier["academic_on"],
            $earlier["previous_academic_on"]
        );
        $token = $f->dropCipher->seal(json_encode($earlier, JSON_THROW_ON_ERROR));
        $receipt = $service->commit($student, $section, $token);
        self::assertCount(1, $receipt["event_ids"]);
        self::assertSame($receipt, $service->commit($student, $section, $review["review_token"]));
        self::assertSame("2026-08-01", $f->academicCredits()->auditFacts($credit, $student)["completed_on"]);
    }

    /** @return list<array<int,array<string,mixed>>> */
    private function recordTables(SisFixture $f): array
    {
        return array_map(
            static fn(string $table): array => $f->sql->rows($table),
            ["sis_history_events", "sis_history_operations", "sis_audit", "sis_academic_credits", "sis_enrollments"],
        );
    }

    public function testConfirmedDateReadsReturnTheRecordedReceiptAndRecordNothing(): void
    {
        foreach (["completion", "period", "chronology"] as $scope) {
            [$f, $student, $section, $enrollment] = $this->fixture();
            $s = $f->academicDates();
            $reason = "Fictional institutional source records.";
            [$review, $commit, $read] = match ($scope) {
                "completion" => [
                    $s->review($student, $section, $enrollment, "2026-07-15", 1, $reason),
                    fn(string $token): array => $s->commit($student, $section, $token),
                    fn(string $token): array => $s->committed($student, $section, $token),
                ],
                "period" => [
                    $s->review($student, $section, $enrollment, "2026-01-12", 1, $reason, AcademicDateKind::Period),
                    fn(string $token): array => $s->commit($student, $section, $token, AcademicDateKind::Period),
                    fn(string $token): array => $s->committed($student, $section, $token, AcademicDateKind::Period),
                ],
                "chronology" => [
                    $s->reviewChronology($student, $section, $enrollment, "2026-01-12", "2026-06-12", 1, $reason),
                    fn(string $token): array => $s->commitChronology($student, $section, $token),
                    fn(string $token): array => $s->committedChronology($student, $section, $token),
                ],
            };
            $before = $this->recordTables($f);
            try {
                $read($review["review_token"]);
                self::fail("An unconfirmed {$scope} review was read back as recorded.");
            } catch (RecordNotFoundException) {
                self::assertSame($before, $this->recordTables($f));
            }
            $receipt = $commit($review["review_token"]);
            $after = $this->recordTables($f);
            self::assertSame($receipt, $read($review["review_token"]), $scope);
            self::assertSame($after, $this->recordTables($f));
            if ($scope === "completion") {
                try {
                    $s->committedChronology($student, $section, $review["review_token"]);
                    self::fail("A completion proof was read as a chronology decision.");
                } catch (ConcurrentModificationException | ValidationException | AccessDeniedException) {
                    self::assertSame($after, $this->recordTables($f));
                }
            }
            $owner = $f->access->actor;
            $f->access->actor = $f->user();
            try {
                $read($review["review_token"]);
                self::fail("Another staff member read the {$scope} confirmation.");
            } catch (AccessDeniedException) {
                self::assertSame($after, $this->recordTables($f));
            }
            $f->access->actor = $owner;
            $f->access->staff = false;
            $f->access->grants = ["sis:gradebook:manage", "sis:student:read"];
            try {
                $read($review["review_token"]);
                self::fail("Ordinary faculty read the {$scope} confirmation.");
            } catch (AccessDeniedException) {
                self::assertSame($after, $this->recordTables($f));
            }
        }
    }
}
