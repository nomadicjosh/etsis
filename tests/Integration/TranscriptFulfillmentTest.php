<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use RuntimeException;
use TranscriptFixture;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Service\TranscriptDocumentRenderer;
use Domain\Transcript\ValueObject\TranscriptIssuer;
use PHPUnit\Framework\TestCase;
use Tests\Support\WorkflowRecoveryFixture;

final class TranscriptFulfillmentTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/TranscriptFixture.php";
    }

    private function renderer(): TranscriptDocumentRenderer
    {
        $stub = $this->createStub(TranscriptDocumentRenderer::class);
        $stub->method("html")->willReturn("<p>Fictional protected transcript</p>");
        $stub->method("pdf")->willReturn("%PDF-1.4 Fictional protected transcript");
        return $stub;
    }

    public function testRealPdfPreparationEncryptsTheImmutableDocumentAndDeliveryRequiresSeparateEvidence(): void
    {
        $t = new TranscriptFixture();
        $f = $t->sis;
        $request = $t->request();
        $service = $t->service();
        $review = $service->review($request);
        $id = new EntityId($review["operation_id"]);
        self::assertSame("pending", $t->repository->request($request)["status"]);
        $saved = $service->prepare($request, $id, $review["revision"], true, $review["review_token"]);
        self::assertSame(
            $saved,
            $service->prepare($request, $id, $review["revision"], true, $review["review_token"]),
        );
        self::assertSame("ready", $t->repository->request($request)["status"]);
        $pdf = $service->pdf($request, $id);
        self::assertStringStartsWith("%PDF-", $pdf);
        self::assertSame($saved["pdf_hash"], hash("sha256", $pdf));
        self::assertSame($pdf, $service->pdf($request, $id));
        $raw = $t->repository->document($id)["encrypted_content"];
        self::assertStringNotContainsString("Fictional University", $raw);
        self::assertStringNotContainsString("%PDF-", $raw);
        self::assertSame([], $f->sql->rows("sis_transcript_deliveries"));
        $at = $f->clock->now()->modify("-1 minute");
        $delivery = $service->reviewDelivery($request, $id, 1, $at, "Fictional pickup receipt 123");
        $operation = new EntityId($delivery["operation_id"]);
        $delivered = $service->deliver(
            $request,
            $id,
            $operation,
            1,
            $at,
            "Fictional pickup receipt 123",
            $delivery["review_token"],
        );
        self::assertSame(
            $delivered,
            $service->deliver(
                $request,
                $id,
                $operation,
                1,
                $at,
                "Fictional pickup receipt 123",
                $delivery["review_token"],
            ),
        );
        self::assertSame("fulfilled", $t->repository->request($request)["status"]);
        self::assertSame(
            "Fictional pickup receipt 123",
            $service->view($request, $id)["delivery"]["evidence"],
        );
        self::assertStringNotContainsString(
            "Fictional pickup receipt",
            json_encode($f->sql->rows("sis_transcript_deliveries")),
        );
        self::assertStringNotContainsString(
            "Fictional pickup receipt",
            json_encode($f->sql->rows("sis_audit")),
        );
        $original = $service->deliveryReceipt($request, $id, $operation);
        self::assertSame($delivered['delivered_at'], $original['delivered_at']);
        $beforeAudit = $f->sql->rows('sis_transcript_deliveries');
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(
            static function () use ($f, $operation): void {
                $f->sql->update(
                    'sis_transcript_deliveries',
                    ['encrypted_content' => 'fictional invalid delivery evidence'],
                    ['id' => $operation->value],
                );
            }
        );
        try {
            $t->service(audit: $audit)->deliveryReceipt($request, $id, $operation);
            self::fail('The delivery evidence changed during the required audit.');
        } catch (ConcurrentModificationException) {
            self::assertSame($beforeAudit, $f->sql->rows('sis_transcript_deliveries'));
            self::assertSame($original, $service->deliveryReceipt($request, $id, $operation));
            self::assertSame($pdf, $service->pdf($request, $id));
        }
    }

    public function testPreparedAndDeliveredReadBackTheConfirmedWritesThroughTheBusesWithoutRecording(): void
    {
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $t = new TranscriptFixture();
        $f = $t->sis;
        $request = $t->request();
        $service = $t->service();
        $buses = new \ServiceBuses($service);
        $review = $service->review($request);
        $id = new EntityId($review['operation_id']);
        try {
            $service->prepared($request, $id, $review['revision']);
            self::fail('Nothing was prepared under the operation yet.');
        } catch (RecordNotFoundException) {
        }
        $buses->commands()->execute(new \Domain\Transcript\Command\PrepareTranscriptDocumentCommand(
            $request,
            $id,
            $review['revision'],
            true,
            $review['review_token'],
        ));
        $audit = $f->sql->rows('sis_audit');
        $prepared = $buses->queries()->execute(
            new \Domain\Transcript\Query\PreparedTranscriptQuery($request, $id, $review['revision']),
        );
        self::assertSame($id->value, $prepared['id']);
        self::assertSame(
            $prepared,
            $service->prepare($request, $id, $review['revision'], true, $review['review_token']),
        );
        self::assertSame($audit, $f->sql->rows('sis_audit'));
        try {
            $service->prepared($request, $id, 'fictional other revision');
            self::fail('The read-back must match the preparation it confirms.');
        } catch (ConcurrentModificationException) {
        }
        $at = $f->clock->now()->modify('-1 minute');
        $evidence = 'Fictional pickup receipt 456';
        $delivery = $service->reviewDelivery($request, $id, 1, $at, $evidence);
        $operation = new EntityId($delivery['operation_id']);
        try {
            $service->delivered($request, $id, $operation, 1, $at, $evidence);
            self::fail('Nothing was delivered under the operation yet.');
        } catch (RecordNotFoundException) {
        }
        $buses->commands()->execute(new \Domain\Transcript\Command\RecordTranscriptDeliveryCommand(
            $request,
            $id,
            $operation,
            1,
            $at,
            $evidence,
            $delivery['review_token'],
        ));
        $audit = $f->sql->rows('sis_audit');
        $delivered = $buses->queries()->execute(new \Domain\Transcript\Query\RecordedTranscriptDeliveryQuery(
            $request,
            $id,
            $operation,
            1,
            $at,
            $evidence,
        ));
        self::assertSame('fulfilled', $delivered['status']);
        self::assertSame($operation->value, $delivered['operation_id']);
        self::assertSame($audit, $f->sql->rows('sis_audit'));
        try {
            $service->delivered($request, $id, $operation, 1, $at, 'Fictional other receipt');
            self::fail('The read-back must match the delivery it confirms.');
        } catch (ConcurrentModificationException) {
        }
    }

    public function testAcademicChangeInvalidatesPreparationAndDeliveryUntilAnUpdatedRevisionIsPrepared(): void
    {
        $t = new TranscriptFixture();
        $f = $t->sis;
        $request = $t->request();
        $service = $t->service($this->renderer());
        $review = $service->review($request);
        $id = new EntityId($review["operation_id"]);
        $service->prepare($request, $id, $review["revision"], true, $review["review_token"]);
        $originalPdf = $service->pdf($request, $id);
        $student = $t->repository->request($request)["student_id"];
        $t->postGrade($request);
        self::assertTrue($service->view($request, $id)["academic_changed"]);
        try {
            $service->deliver(
                $request,
                $id,
                EntityId::generate(),
                1,
                $f->clock->now(),
                "Fictional stale delivery",
                "",
            );
            self::fail("A stale document was delivered.");
        } catch (ConcurrentModificationException) {
            self::assertSame("ready", $t->repository->request($request)["status"]);
        }
        $fresh = $service->review($request);
        $replacement = new EntityId($fresh["operation_id"]);
        $service->prepare($request, $replacement, $fresh["revision"], true, $fresh["review_token"]);
        self::assertFalse($service->view($request, $id)["is_latest"]);
        self::assertSame($originalPdf, $service->pdf($request, $id));
        self::assertSame("A", $service->view($request, $replacement)["snapshot"]["credits"][0]["grade_code"]);
        self::assertCount(2, $f->sql->rows("sis_transcript_documents"));
        $delivery = $service->reviewDelivery(
            $request,
            $replacement,
            2,
            $f->clock->now(),
            "Fictional corrected delivery",
        );
        $service->deliver(
            $request,
            $replacement,
            new EntityId($delivery["operation_id"]),
            2,
            $f->clock->now(),
            "Fictional corrected delivery",
            $delivery["review_token"],
        );
        self::assertSame("fulfilled", $t->repository->request($request)["status"]);
    }

    public function testAChangeDuringPdfRenderingRejectsThePreparedBytesWithoutSavingAPartialDocument(): void
    {
        $t = new TranscriptFixture();
        $f = $t->sis;
        $request = $t->request();
        $renderer = $this->createStub(TranscriptDocumentRenderer::class);
        $renderer->method("html")->willReturn("<p>Fictional protected transcript</p>");
        $renderer
            ->method("pdf")
            ->willReturnCallback(static function (array $snapshot) use ($t, $request): string {
                $t->postGrade($request);
                return "%PDF-1.4 Fictional changed during render";
            });
        $service = $t->service($renderer);
        $review = $service->review($request);
        try {
            $service->prepare(
                $request,
                new EntityId($review["operation_id"]),
                $review["revision"],
                true,
                $review["review_token"],
            );
            self::fail("An unreviewed academic change was saved into a prepared request.");
        } catch (ConcurrentModificationException) {
            self::assertSame("pending", $t->repository->request($request)["status"]);
            self::assertSame([], $f->sql->rows("sis_transcript_documents"));
        }
    }

    public function testStaffMustHaveBothTranscriptAndAcademicReadGrantsAndCannotMoveDocumentsBetweenRequests(): void
    {
        $t = new TranscriptFixture();
        $f = $t->sis;
        $request = $t->request();
        $service = $t->service($this->renderer());
        $review = $service->review($request);
        $id = new EntityId($review["operation_id"]);
        $service->prepare($request, $id, $review["revision"], true, $review["review_token"]);
        $other = $t->request();
        try {
            $service->pdf($other, $id);
            self::fail("A document moved to another request.");
        } catch (RecordNotFoundException) {
            self::assertTrue(true);
        }
        $f->access->staff = false;
        foreach ([[], ["sis:student:read"], ["sis:transcript:manage"]] as $grants) {
            $f->access->grants = $grants;
            foreach (["review", "pdf", "view", "current"] as $method) {
                try {
                    match ($method) {
                        "review" => $service->review($request),
                        "pdf" => $service->pdf($request, $id),
                        "view" => $service->view($request, $id),
                        "current" => $service->current($request),
                    };
                    self::fail("A student owner or insufficient office grant accessed an official document.");
                } catch (AccessDeniedException) {
                    self::assertTrue(true);
                }
            }
        }
    }

    public function testInstitutionalIssuerAndExplicitReleaseReviewAreRequired(): void
    {
        $t = new TranscriptFixture();
        $request = $t->request();
        $service = $t->service($this->renderer(), issuer: new TranscriptIssuer());
        $review = $service->review($request);
        foreach ([false, true] as $confirmed) {
            try {
                $service->prepare(
                    $request,
                    new EntityId($review["operation_id"]),
                    $review["revision"],
                    $confirmed,
                    $review["review_token"],
                );
                self::fail("An unconfigured or unreviewed official document was issued.");
            } catch (ValidationException) {
                self::assertNull($t->repository->latest($request));
            }
        }
    }

    public function testTranscriptGpaExcludesInProgressAndWithdrawnCreditsAndOmitsDroppedCourses(): void
    {
        $t = new TranscriptFixture();
        $f = $t->sis;
        $f->gradeScale([
            ['code' => 'A', 'min_score_milli' => 0, 'max_score_milli' => 100000,
                'points_milli' => 4000, 'passes' => true, 'counts_gpa' => true],
            ['code' => 'W', 'min_score_milli' => null, 'max_score_milli' => null,
                'points_milli' => 0, 'passes' => false, 'counts_gpa' => false],
        ]);
        $request = $t->request();
        $student = new EntityId($t->repository->request($request)["student_id"]);
        $enrollment = $f->sql->rows("sis_enrollments", ["student_id" => $student->value])[0];
        $sectionId = new EntityId($enrollment['section_id']);
        $choices = $f->academicCredits()->choices($student, $sectionId, new EntityId($enrollment['id']));
        $grade = array_column($choices['items'], 'id', 'code')['A'];
        $t->campus->gradebook->finalGrade($student, $sectionId, new EntityId($grade), 0);
        $progress = $f->section(20, 0);
        $withdrawn = $f->section(20, 0);
        $dropped = $f->section(20, 0);
        foreach ([$progress, $withdrawn, $dropped] as $section) {
            $f->service->register($student, $section->id);
        }
        $f->service->drop($student, $dropped->id);
        $f->clock->time = new DateTimeImmutable("2026-08-20T10:00:00-07:00");
        $f->publishDropPolicy(
            $f->term,
            -1,
            new \Domain\Registration\ValueObject\DropWindows([["through" => null, "grade_code" => "W"]]),
        );
        $f->service->drop($student, $withdrawn->id);
        $review = $t->service($this->renderer())->review($request)["snapshot"];
        self::assertCount(3, $review["credits"]);
        self::assertSame(
            ["attempted_milli" => 9000, "completed_milli" => 3000, "gpa_milli" => 4000],
            $review["totals"],
        );
        self::assertContains("W", array_column($review["credits"], "grade_code"));
    }

    public function testOversizedAcademicRecordsFailBeforeRenderingInsteadOfProducingPartialTranscripts(): void
    {
        $t = new TranscriptFixture();
        $f = $t->sis;
        $request = $t->request();
        $student = $t->repository->request($request)["student_id"];
        $credit = $f->sql->rows("sis_academic_credits", ["student_id" => $student])[0];
        for ($i = 0; $i < 500; ++$i) {
            $f->sql->insert(
                "sis_academic_credits",
                array_replace($credit, [
                    "id" => EntityId::generate()->value,
                    "source_id" => EntityId::generate()->value,
                ]),
            );
        }
        $renderer = $this->createMock(TranscriptDocumentRenderer::class);
        $renderer->expects(self::never())->method("pdf");
        $this->expectException(ValidationException::class);
        $t->service($renderer)->review($request);
    }

    public function testDeliveryAuditFailureRollsBackEvidenceAndFulfillmentWhileKeepingPreparedBytes(): void
    {
        $t = new TranscriptFixture();
        $request = $t->request();
        $service = $t->service($this->renderer());
        $review = $service->review($request);
        $id = new EntityId($review["operation_id"]);
        $service->prepare($request, $id, $review["revision"], true, $review["review_token"]);
        $bytes = $service->pdf($request, $id);
        $audit = $this->createStub(AuditTrail::class);
        $audit
            ->method("record")
            ->willReturnCallback(static function (EntityId $actor, string $action, EntityId $subject): void {
                if ($action === "transcript.delivery_recorded") {
                    throw new RuntimeException("Fictional delivery audit failure");
                }
            });
        $delivery = $service->reviewDelivery(
            $request,
            $id,
            1,
            $t->sis->clock->now(),
            "Fictional failed collection",
        );
        try {
            $t->service($this->renderer(), $audit)->deliver(
                $request,
                $id,
                new EntityId($delivery["operation_id"]),
                1,
                $t->sis->clock->now(),
                "Fictional failed collection",
                $delivery["review_token"],
            );
            self::fail("Partially audited delivery was marked fulfilled.");
        } catch (RuntimeException $error) {
            self::assertSame("Fictional delivery audit failure", $error->getMessage());
        }
        self::assertSame("ready", $t->repository->request($request)["status"]);
        self::assertSame([], $t->sis->sql->rows("sis_transcript_deliveries"));
        self::assertSame($bytes, $service->pdf($request, $id));
    }

    public function testLateAuditFailureRollsBackPreparedDocumentAndReadyStatus(): void
    {
        $t = new TranscriptFixture();
        $request = $t->request();
        $audit = $this->createStub(AuditTrail::class);
        $audit
            ->method("record")
            ->willReturnCallback(static function (EntityId $actor, string $action, EntityId $subject): void {
                if ($action === "transcript.document_prepared") {
                    throw new RuntimeException("Fictional document audit failure");
                }
            });
        $service = $t->service($this->renderer(), $audit);
        $review = $service->review($request);
        try {
            $service->prepare(
                $request,
                new EntityId($review["operation_id"]),
                $review["revision"],
                true,
                $review["review_token"],
            );
            self::fail("A partially audited document was issued.");
        } catch (RuntimeException $error) {
            self::assertSame("Fictional document audit failure", $error->getMessage());
        }
        self::assertNull($t->repository->latest($request));
        self::assertSame("pending", $t->repository->request($request)["status"]);
    }

    public function testChangedEncryptedOriginalAndDeliveryRollBackBeforeReturningConfirmation(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $fixture = new WorkflowRecoveryFixture();
        try {
            $this->verifyFulfillmentAfterAuditChanges(new TranscriptFixture(new \CampusFixture($fixture->sis)));
        } finally {
            $fixture->close();
        }
    }

    private function verifyFulfillmentAfterAuditChanges(TranscriptFixture $t): void
    {
        $request = $t->request();
        $service = $t->service($this->renderer());
        $review = $service->review($request);
        $id = new EntityId($review['operation_id']);
        $on = $t->sis->clock->now();
        $evidence = 'Fictional verified collection.';
        $operation = null;
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(
            static function (EntityId $actor, string $action) use ($t, $id, &$operation): void {
                $table = $action === 'transcript.document_prepared'
                    ? 'sis_transcript_documents' : 'sis_transcript_deliveries';
                $reference = $action === 'transcript.document_prepared' ? $id : $operation;
                $t->sis->sql->update($table, ['encrypted_content' => 'Fictional damaged evidence'], [
                    'id' => $reference->value,
                ]);
            }
        );
        $faulty = $t->service($this->renderer(), $audit);
        try {
            $faulty->prepare($request, $id, $review['revision'], true, $review['review_token']);
            self::fail('The changed original was acknowledged.');
        } catch (ConcurrentModificationException) {
            self::assertNull($t->repository->latest($request));
            self::assertSame('pending', $t->repository->request($request)['status']);
        }
        $service->prepare($request, $id, $review['revision'], true, $review['review_token']);
        $original = $service->pdf($request, $id);
        $delivery = $service->reviewDelivery($request, $id, 1, $on, $evidence);
        $operation = new EntityId($delivery['operation_id']);
        try {
            $faulty->deliver($request, $id, $operation, 1, $on, $evidence, $delivery['review_token']);
            self::fail('The changed delivery evidence was acknowledged.');
        } catch (ConcurrentModificationException) {
            self::assertNull($t->repository->delivery($operation));
            self::assertSame('ready', $t->repository->request($request)['status']);
        }
        $saved = $service->deliver($request, $id, $operation, 1, $on, $evidence, $delivery['review_token']);
        self::assertSame($saved, $service->deliveryReceipt($request, $id, $operation));
        self::assertSame($original, $service->pdf($request, $id));
    }
}
