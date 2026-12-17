<?php

declare(strict_types=1);

namespace Tests\Integration;

require_once dirname(__DIR__) . "/Support/TransferAwardFixture.php";
require_once dirname(__DIR__) . "/Support/TranscriptFixture.php";

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\ValueObject\AwardChange;
use DomainException;
use HiatusFixture;
use Infrastructure\Persistence\Repository\SqlTransferRepository;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TranscriptFixture;
use TransferAwardFixture;

final class TransferAwardCorrectionTest extends TestCase
{
    private function fixture(bool $legacy = false): TransferAwardFixture
    {
        $h = new HiatusFixture();
        return new TransferAwardFixture($h->sis, $h->cipher, legacy: $legacy);
    }
    private function post(TransferAwardFixture $t, AwardChange $change): array
    {
        $service = $t->service();
        $review = $service->preview($t->student, $t->award, $change);
        $op = new EntityId($review["operation_id"]);
        $saved = $service->confirm(
            $t->student,
            $t->award,
            $op,
            $change,
            $review["revision"],
            $review["review_token"],
        );
        self::assertSame(
            $saved,
            $service->confirm(
                $t->student,
                $t->award,
                $op,
                $change,
                $review["revision"],
                $review["review_token"],
            ),
        );
        return $saved;
    }

    private function preserved(TransferAwardFixture $t): array
    {
        $tables = [
            "sis_history_events",
            "sis_history_streams",
            "sis_history_operations",
            "sis_academic_credits",
            "sis_transfer_awards",
            "sis_transfer_award_changes",
            "sis_transfer_credit_streams",
            "sis_work_pursuit_scopes",
        ];
        return [array_map($t->sis->sql->rows(...), $tables), $t->sis->financialEvents()];
    }

    public static function correctionActions(): array
    {
        return ["correction" => ["amend"], "void" => ["void"], "reinstatement" => ["reinstate"]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider("correctionActions")]
    public function testEveryNewCorrectionRequiresAnUnexpiredReview(string $action): void
    {
        $t = $this->fixture();
        if ($action === "reinstate") {
            $this->post($t, new AwardChange("void", null, null, "Fictional preparation for reinstatement."));
        }
        $change = new AwardChange(
            $action,
            $action === "void" ? null : 4000,
            $action === "void" ? null : "B",
            "Fictional reviewed transfer correction.",
        );
        $service = $t->service();
        $review = $service->preview($t->student, $t->award, $change);
        $operation = new EntityId($review["operation_id"]);
        $before = $this->preserved($t);
        try {
            $service->confirm($t->student, $t->award, $operation, $change, $review["revision"]);
            self::fail("An unconfirmed older hash was accepted as a current review.");
        } catch (ValidationException) {
            self::assertSame($before, $this->preserved($t));
        }
        $t->sis->clock->time = $t->sis->clock->time->modify("+20 minutes");
        try {
            $service->confirm(
                $t->student,
                $t->award,
                $operation,
                $change,
                $review["revision"],
                $review["review_token"],
            );
            self::fail("An expired review changed the award.");
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->preserved($t));
        }
        $fresh = $service->preview($t->student, $t->award, $change);
        $service->confirm(
            $t->student,
            $t->award,
            new EntityId($fresh["operation_id"]),
            $change,
            $fresh["revision"],
            $fresh["review_token"],
        );
        self::assertSame($action, $t->repository->action(new EntityId($fresh["operation_id"]))["kind"]);
    }

    public function testReviewProofIsBoundToItsActorOperationAndPayload(): void
    {
        $t = $this->fixture();
        $service = $t->service();
        $change = new AwardChange("amend", 4000, "B", "Fictional actor-bound review.");
        $review = $service->preview($t->student, $t->award, $change);
        $actor = $t->sis->access->actor;
        $t->sis->access->actor = $t->sis->user();
        $before = $this->preserved($t);
        try {
            $service->confirm(
                $t->student,
                $t->award,
                new EntityId($review["operation_id"]),
                $change,
                $review["revision"],
                $review["review_token"],
            );
            self::fail("A different staff member confirmed the review.");
        } catch (AccessDeniedException) {
            self::assertSame($before, $this->preserved($t));
        }
        $t->sis->access->actor = $actor;
        try {
            $service->confirm(
                $t->student,
                $t->award,
                EntityId::generate(),
                $change,
                $review["revision"],
                $review["review_token"],
            );
            self::fail("A different operation reused the review.");
        } catch (ValidationException) {
            self::assertSame($before, $this->preserved($t));
        }
        $this->expectException(ConcurrentModificationException::class);
        $service->confirm(
            $t->student,
            $t->award,
            new EntityId($review["operation_id"]),
            new AwardChange("amend", 4000, "B", "Different request reason."),
            $review["revision"],
            $review["review_token"],
        );
    }

    public static function lateFailures(): array
    {
        return [
            "tracked expiry" => [false, "expiry"],
            "older expiry" => [true, "expiry"],
            "tracked permissions" => [false, "permissions"],
            "older permissions" => [true, "permissions"],
            "tracked actor" => [false, "actor"],
            "older actor" => [true, "actor"],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider("lateFailures")]
    public function testCompletionTimeChecksRollBackTheEntireCorrection(bool $legacy, string $failure): void
    {
        $t = $this->fixture($legacy);
        $f = $t->sis;
        $other = $f->user();
        $f->access->staff = false;
        $f->access->grants = ["sis:transfer:manage", "sis:student:read"];
        $change = new AwardChange("amend", 4000, "B", "Fictional completion-time checks.");
        $review = $t->service()->preview($t->student, $t->award, $change);
        $before = $this->preserved($t);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method("record")->willReturnCallback(function () use ($f, $other, $failure): void {
            if ($failure === "expiry") {
                $f->clock->time = $f->clock->time->modify("+20 minutes");
            } elseif ($failure === "actor") {
                $f->access->actor = $other;
            } else {
                $f->access->grants = [];
            }
        });
        try {
            $t->service($audit)->confirm(
                $t->student,
                $t->award,
                new EntityId($review["operation_id"]),
                $change,
                $review["revision"],
                $review["review_token"],
            );
            self::fail("The correction committed after its review or authority was lost.");
        } catch (ConcurrentModificationException | AccessDeniedException $error) {
            self::assertSame(
                $failure === "expiry" ? ConcurrentModificationException::class : AccessDeniedException::class,
                $error::class,
            );
            self::assertSame($before, $this->preserved($t));
        }
    }

    public function testCompletedRetriesPreserveEarlierReceiptsAfterExpiryAndLaterCorrections(): void
    {
        $t = $this->fixture();
        $service = $t->service();
        $change = new AwardChange("amend", 4000, "B", "Fictional first accepted correction.");
        $review = $service->preview($t->student, $t->award, $change);
        $operation = new EntityId($review["operation_id"]);
        $receipt = $service->confirm(
            $t->student,
            $t->award,
            $operation,
            $change,
            $review["revision"],
            $review["review_token"],
        );
        $this->post($t, new AwardChange("void", null, null, "Fictional later void."));
        $before = $this->preserved($t);
        $t->sis->clock->time = $t->sis->clock->time->modify("+1 hour");
        self::assertSame(
            $receipt,
            $service->confirm(
                $t->student,
                $t->award,
                $operation,
                $change,
                $review["revision"],
                $review["review_token"],
            ),
        );
        self::assertSame(
            $receipt,
            $service->confirm($t->student, $t->award, $operation, $change, $review["revision"]),
        );
        self::assertSame($before, $this->preserved($t));
        $saved = $service->correction($t->student, $t->award, $operation);
        self::assertSame(4000, $saved['credits_milli']);
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->with(
            $t->sis->access->actor,
            'transfer.correction_receipt_read',
            $t->award,
        )->willReturnCallback(static function () use ($t, $operation): void {
            $t->sis->sql->update(
                'sis_history_operations',
                ['sealed_receipt' => 'fictional invalid transfer correction receipt'],
                ['id' => $operation->value],
            );
        });
        try {
            $t->service($audit)->correction($t->student, $t->award, $operation);
            self::fail('Lookup returned the transfer correction after its protected evidence changed.');
        } catch (CorruptHistoryException) {
            self::assertSame($saved, $service->correction($t->student, $t->award, $operation));
        }
    }

    public function testPrivateAwardReadsAndReviewsRecheckAuthorityAfterRequiredAudit(): void
    {
        $t = $this->fixture();
        $f = $t->sis;
        $f->access->staff = false;
        $audit = $this->createStub(AuditTrail::class);
        $audit->method("record")->willReturnCallback(function () use ($f): void {
            $f->access->grants = [];
        });
        $service = $t->service($audit);
        $before = $this->preserved($t);
        foreach (["view", "preview", "history"] as $task) {
            $f->access->grants = ["sis:transfer:manage", "sis:student:read"];
            try {
                if ($task === "preview") {
                    $service->preview(
                        $t->student,
                        $t->award,
                        new AwardChange("void", null, null, "Fictional private review."),
                    );
                } else {
                    $service->$task($t->student, $t->award);
                }
                self::fail("A protected transfer response survived lost authority.");
            } catch (AccessDeniedException) {
                self::assertSame($before, $this->preserved($t));
            }
        }
    }
    public function testCorrectionRetainsOriginalHistoryAndDoesNotChangeCatalogOrFinancialEvents(): void
    {
        $t = $this->fixture();
        $f = $t->sis;
        $service = $t->service();
        $original = $service->view($t->student, $t->award);
        $events = $f->financialEvents();
        $this->post(
            $t,
            new AwardChange("amend", 3125, "b", "Fictional corrected evaluation <script>private</script>"),
        );
        $current = $service->view($t->student, $t->award);
        self::assertSame(3125, $current["credit"]["completed_milli"]);
        self::assertSame(9375, $current["credit"]["grade_points_milli"]);
        self::assertSame(1, $current["credit"]["version"]);
        self::assertSame("B", $current["grade_code"]);
        self::assertSame($original["credit"]["course_code"], $current["credit"]["course_code"]);
        self::assertSame($events, $f->financialEvents());
        self::assertSame(
            3000,
            $f->sql->one("sis_transfer_equivalencies", ["id" => $t->equivalency->id->value])["credits_milli"],
        );
        $history = $service->history($t->student, $t->award)["items"];
        self::assertCount(1, $history);
        self::assertSame(3000, $history[0]["before"]["completed_milli"]);
        self::assertSame(3125, $history[0]["after"]["completed_milli"]);
        self::assertSame(1, $history[0]["after"]["version"]);
        foreach (["sis_transfer_award_changes", "sis_audit"] as $table) {
            self::assertStringNotContainsString(
                "Fictional corrected evaluation",
                json_encode($f->sql->rows($table)),
            );
        }
    }
    public function testVoidingAndReinstatingChangeFutureEligibilityButKeepExistingEnrollments(): void
    {
        $t = $this->fixture();
        $f = $t->sis;
        $follow = $f->section(20, 0);
        $f->registration->addPrerequisite($follow->courseId, $t->course);
        self::assertTrue($f->prerequisitesMet($t->student, $follow->courseId));
        $enrollment = $f->service->register($t->student, $follow->id);
        $this->post($t, new AwardChange("void", null, null, "Fictional duplicate evaluation"));
        $voided = $t->service()->view($t->student, $t->award)["credit"];
        self::assertSame("V", $voided["status"]);
        self::assertSame(0, $voided["attempted_milli"]);
        self::assertSame(0, $voided["completed_milli"]);
        self::assertSame(0, $voided["grade_points_milli"]);
        self::assertNull($voided["grade_id"]);
        self::assertFalse($f->prerequisitesMet($t->student, $follow->courseId));
        $beforeRetry = $f->sql->rows('sis_history_events');
        self::assertSame($t->credit->value, $t->opening->award($t->openingRequest)->value);
        self::assertSame($beforeRetry, $f->sql->rows('sis_history_events'));
        self::assertSame('V', $t->service()->view($t->student, $t->award)['credit']['status']);
        try {
            $t->opening->award($t->request($t->courseVersion, operation: EntityId::generate()));
            self::fail('A new confirmation silently reinstated an existing voided award.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame('V', $t->service()->view($t->student, $t->award)['credit']['status']);
        }
        self::assertTrue($f->registration->enrollment($t->student, $follow->id)->status->isEnrolled());
        $credits = new SqlTransferRepository($f->sql, $f->gradeCatalog())->transcript($t->student);
        self::assertSame(
            "Voided",
            array_values(array_filter($credits, fn(array $r): bool => $r["id"] === $t->credit->value))[0][
                "grade_code"
            ],
        );
        $this->post($t, new AwardChange("reinstate", 3000, "TR", "Fictional reinstatement approved"));
        self::assertTrue($f->prerequisitesMet($t->student, $follow->courseId));
        self::assertSame(
            $enrollment->id->value,
            $f->registration->enrollment($t->student, $follow->id)->id->value,
        );
    }
    public function testOldReviewCannotBeReusedAfterAnotherCorrectionOrAnAbaChange(): void
    {
        $t = $this->fixture();
        $service = $t->service();
        $change = new AwardChange("amend", 4000, "B", "Fictional stale correction");
        $review = $service->preview($t->student, $t->award, $change);
        $this->post($t, new AwardChange("amend", 5000, "B", "Fictional intervening change"));
        $this->post($t, new AwardChange("amend", 3000, "TR", "Fictional restored values"));
        $this->expectException(ConcurrentModificationException::class);
        $service->confirm(
            $t->student,
            $t->award,
            new EntityId($review["operation_id"]),
            $change,
            $review["revision"],
            $review["review_token"],
        );
    }
    public function testGradeAndIdentityChangesInvalidateTheReviewedProposal(): void
    {
        $t = $this->fixture();
        $service = $t->service();
        $change = new AwardChange("amend", 4000, "B", "Fictional grade policy correction");
        $review = $service->preview($t->student, $t->award, $change);
        $t->sis->sql->update("sis_grades", ["points_milli" => 3500], ["code" => "B"]);
        try {
            $service->confirm(
                $t->student,
                $t->award,
                new EntityId($review["operation_id"]),
                $change,
                $review["revision"],
                $review["review_token"],
            );
            self::fail("Stale grade accepted.");
        } catch (ConcurrentModificationException) {
            self::assertCount(0, $t->sis->sql->rows("sis_transfer_award_changes"));
        }
        $review = $service->preview($t->student, $t->award, $change);
        $t->sis->sql->update(
            "sis_persons",
            ["given_name" => "Fictional corrected name"],
            ["id" => $review["record"]["person_id"]],
        );
        $this->expectException(ConcurrentModificationException::class);
        $service->confirm(
            $t->student,
            $t->award,
            new EntityId($review["operation_id"]),
            $change,
            $review["revision"],
            $review["review_token"],
        );
    }
    public function testReceiptIsBoundToActorPayloadAndAwardAndStillRequiresCurrentPermissions(): void
    {
        $t = $this->fixture();
        $f = $t->sis;
        $service = $t->service();
        $change = new AwardChange("amend", 4000, "B", "Fictional durable reason");
        $review = $service->preview($t->student, $t->award, $change);
        $op = new EntityId($review["operation_id"]);
        $saved = $service->confirm(
            $t->student,
            $t->award,
            $op,
            $change,
            $review["revision"],
            $review["review_token"],
        );
        $f->sql->update("sis_grades", ["passes" => 0], ["code" => "B"]);
        self::assertSame(
            $saved,
            $service->confirm(
                $t->student,
                $t->award,
                $op,
                $change,
                $review["revision"],
                $review["review_token"],
            ),
        );
        self::assertSame($saved, $service->receipt($t->student, $t->award, $op));
        $f->access->actor = $f->user();
        try {
            $service->confirm(
                $t->student,
                $t->award,
                $op,
                $change,
                $review["revision"],
                $review["review_token"],
            );
            self::fail("Another actor reused receipt.");
        } catch (ConcurrentModificationException) {
            self::assertCount(1, $f->sql->rows("sis_transfer_award_changes"));
        }
        $f->access->staff = false;
        $f->access->grants = ["sis:transfer:manage"];
        $this->expectException(AccessDeniedException::class);
        $service->receipt($t->student, $t->award, $op);
    }
    public function testBothRegistrarGrantsAndCorrectStudentNestingAreRequired(): void
    {
        $t = $this->fixture();
        $f = $t->sis;
        $service = $t->service();
        $other = $f->student()->id;
        try {
            $service->view($other, $t->award);
            self::fail("Award crossed student boundary.");
        } catch (RecordNotFoundException) {
            self::assertTrue(true);
        }
        foreach ([["sis:student:read"], ["sis:transfer:manage"], []] as $grants) {
            $f->access->staff = false;
            $f->access->grants = $grants;
            foreach (["view", "history"] as $method) {
                try {
                    $service->$method($t->student, $t->award);
                    self::fail("Insufficient grants exposed transfer history.");
                } catch (AccessDeniedException) {
                    self::assertTrue(true);
                }
            }
        }
    }
    public function testLateAuditFailureRollsBackCreditAndImmutableHistoryTogether(): void
    {
        $t = $this->fixture();
        $change = new AwardChange("amend", 4000, "B", "Fictional interrupted correction");
        $review = $t->service()->preview($t->student, $t->award, $change);
        $op = new EntityId($review["operation_id"]);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method("record")->willThrowException(new RuntimeException("Fictional audit failure"));
        try {
            $t->service($audit)->confirm(
                $t->student,
                $t->award,
                $op,
                $change,
                $review["revision"],
                $review["review_token"],
            );
            self::fail("Partial correction committed.");
        } catch (RuntimeException $e) {
            self::assertSame("Fictional audit failure", $e->getMessage());
        }
        self::assertSame(0, $t->service()->view($t->student, $t->award)["credit"]["version"]);
        self::assertNull($t->repository->action($op));
    }
    public function testValidationAndStateTransitionsDoNotAlterTheAward(): void
    {
        $t = $this->fixture();
        $cases1 = [
            ["void", 3000, null, "Fictional"],
            ["amend", 0, "TR", "Fictional"],
            ["amend", 3000, "TR", ""],
            ["amend", 3000, "F", "Fictional"],
            ["amend", 3000, "TR", "No change"],
        ];
        foreach ($cases1 as $args) {
            try {
                $t->service()->preview($t->student, $t->award, new AwardChange(...$args));
                self::fail("Invalid correction accepted.");
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
        $this->expectException(DomainException::class);
        $t->service()->preview(
            $t->student,
            $t->award,
            new AwardChange("reinstate", 3000, "TR", "Cannot reopen active award"),
        );
    }
    public function testHistoryPagesUseAcademicVersionsAndRejectAForeignCursor(): void
    {
        $t = $this->fixture();
        for ($i = 0; $i < 53; ++$i) {
            $this->post($t, new AwardChange("amend", 3001 + $i, "TR", "Fictional correction " . $i));
        }
        $first = $t->service()->history($t->student, $t->award);
        self::assertSame($t->student->value, $first["student_id"]);
        self::assertSame($t->award->value, $first["award_id"]);
        self::assertNull($first["after"]);
        self::assertCount(50, $first["items"]);
        self::assertSame(range(53, 4), array_column($first["items"], "version"));
        $next = $t->service()->history($t->student, $t->award, new EntityId($first["next_after"]));
        self::assertSame($first["next_after"], $next["after"]);
        self::assertSame([3, 2, 1], array_column($next["items"], "version"));
        self::assertNull($next["next_after"]);
        $this->expectException(RecordNotFoundException::class);
        $t->service()->history($t->student, $t->award, EntityId::generate());
    }

    public function testAmendmentInvalidatesPreparedTranscriptWithoutRewritingTheDocument(): void
    {
        $tx = new TranscriptFixture();
        $request = $tx->request();
        $student = new EntityId($tx->repository->request($request)["student_id"]);
        $t = new TransferAwardFixture($tx->sis, $tx->campus->cipher, $student);
        $renderer = $this->createStub(\Domain\Transcript\Service\TranscriptDocumentRenderer::class);
        $renderer->method("html")->willReturn("<p>Fictional protected transcript</p>");
        $renderer->method("pdf")->willReturn("%PDF-1.4 Fictional transfer snapshot");
        $documents = $tx->service($renderer);
        $review = $documents->review($request);
        $document = new EntityId($review["operation_id"]);
        $documents->prepare($request, $document, $review["revision"], true, $review["review_token"]);
        $original = $documents->pdf($request, $document);
        $delivery = $documents->reviewDelivery(
            $request,
            $document,
            1,
            $tx->sis->clock->now(),
            "Fictional pickup",
        );
        $this->post($t, new AwardChange("void", null, null, "Fictional void invalidates preparation"));
        self::assertSame($original, $documents->pdf($request, $document));
        $this->expectException(ConcurrentModificationException::class);
        $documents->deliver(
            $request,
            $document,
            new EntityId($delivery["operation_id"]),
            1,
            $tx->sis->clock->now(),
            "Fictional pickup",
            $delivery["review_token"],
        );
    }
}
