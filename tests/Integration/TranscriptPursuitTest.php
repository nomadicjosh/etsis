<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Service\TranscriptPursuitSource;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use PHPUnit\Framework\TestCase;
use TranscriptFixture;

final class TranscriptPursuitTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/TranscriptFixture.php';
        require_once dirname(__DIR__) . '/Support/TransferAwardFixture.php';
    }

    private function fixture(): array
    {
        $t = new TranscriptFixture();
        $s = $t->sis;
        $s->gradeScale([
            ['code' => 'A', 'min_score_milli' => 90000, 'max_score_milli' => 100000,
                'points_milli' => 4000, 'passes' => true, 'counts_gpa' => true],
            ['code' => 'B', 'min_score_milli' => 80000, 'max_score_milli' => 89999,
                'points_milli' => 3000, 'passes' => true, 'counts_gpa' => true],
            ['code' => 'TR', 'min_score_milli' => null, 'max_score_milli' => null,
                'points_milli' => 0, 'passes' => true, 'counts_gpa' => false],
        ]);
        $request = $t->request();
        $student = new EntityId($t->repository->request($request)['student_id']);
        $first = $s->workPursuits()->activePursuit($student);
        $row = $s->sql->rows('sis_enrollments', ['student_id' => $student->value])[0];
        $this->grade($t, $student, new EntityId($row['section_id']), 'A');
        $oldCredit = new EntityId($s->sql->one('sis_academic_credits', ['source_id' => $row['id']])['id']);
        $next = $this->changeProgram($t, $student, 'NEXT');
        $section = $s->section(20, 0);
        $enrollment = $s->service->register($student, $section->id, true);
        $this->grade($t, $student, $section->id, 'B');
        $newCredit = new EntityId($s->sql->one('sis_academic_credits', ['source_id' => $enrollment->id->value])['id']);
        return [$t, $request, $student, $first, $next, $oldCredit, $newCredit];
    }

    private function changeProgram(TranscriptFixture $t, EntityId $student, string $code): EntityId
    {
        $s = $t->sis;
        $program = EntityId::generate();
        $s->sql->insert('sis_programs', ['id' => $program->value, 'code' => $code,
            'title' => 'Fictional next program']);
        $identity = $s->admissions->student($student);
        $revision = hash('sha256', json_encode([$identity->id->value, $identity->personId->value,
            $identity->programId->value, $identity->entryTermId->value, $identity->active], JSON_THROW_ON_ERROR));
        $review = $s->programAssignmentService()->reviewChange(
            $student,
            $program,
            $s->term,
            $revision,
            'Fictional reviewed program change.'
        );
        $result = $s->programAssignmentService()->changeProgram($student, $review['review_token']);
        return new EntityId($result['assignment_id']);
    }

    private function grade(TranscriptFixture $t, EntityId $student, EntityId $section, string $code): void
    {
        $enrollment = $t->sis->registration->enrollment($student, $section);
        $ledger = $t->sis->academicCredits();
        $choices = array_column($ledger->choices($student, $section, $enrollment->id)['items'], 'id', 'code');
        $review = $ledger->review($student, $section, $enrollment->id, new EntityId($choices[$code]), 0);
        $ledger->commit($student, $section, $review['review_token']);
    }

    private function decision(
        TranscriptFixture $t,
        EntityId $student,
        EntityId $credit,
        EntityId $target,
        string $action,
    ): void {
        $service = $t->sis->workPursuits();
        $review = $service->review($student, $credit, $target, $action, 'Fictional protected attribution evidence.');
        $service->commit($student, $credit, $review['review_token']);
    }

    private function facts(TranscriptFixture $t): array
    {
        $result = [];
        foreach (
            ['sis_history_events', 'sis_history_operations', 'sis_history_streams', 'sis_academic_credits',
            'sis_enrollments', 'sis_student_accounts', 'sis_transcript_documents', 'sis_transcript_requests',
            'sis_work_pursuit_scopes'] as $table
        ) {
            $result[$table] = $t->sis->sql->rows($table);
        }
        return $result;
    }

    public function testClosedAndCurrentPursuitsHaveSeparateWorkAndReuseDoesNotDuplicateIt(): void
    {
        [$t, $request, $student, $old, $next, $oldCredit, $newCredit] = $this->fixture();
        $this->decision($t, $student, $oldCredit, $next, 'approve_reuse');
        $before = $this->facts($t);
        $service = $t->service();
        $whole = $service->review($request);
        self::assertArrayNotHasKey('work_scope', $whole['snapshot']);
        self::assertSame(6000, $whole['snapshot']['totals']['completed_milli']);
        $prior = $service->review($request, assignment: $old)['snapshot'];
        $current = $service->review($request, assignment: $next)['snapshot'];
        self::assertSame([$oldCredit->value], array_column($prior['credits'], 'id'));
        self::assertSame([$newCredit->value], array_column($current['credits'], 'id'));
        self::assertSame('closed', $prior['program_verification']['status']);
        self::assertSame($old->value, $prior['work_scope']['assignment_id']);
        self::assertSame('NEXT', $current['program']['code']);
        self::assertSame(4000, $prior['totals']['gpa_milli']);
        self::assertSame(3000, $current['totals']['gpa_milli']);
        self::assertSame(3000, $current['totals']['completed_milli']);
        self::assertSame($before, $this->facts($t));
        self::assertSame(['active', 'closed'], array_values(array_unique(array_column($whole['pursuits'], 'status'))));
    }

    public function testPreparedScopeBindsTheProofAndOriginalRetryAndSurvivesPrimaryProgramChanges(): void
    {
        [$t, $request, $student, $old] = $this->fixture();
        $service = $t->service();
        $review = $service->review($request, assignment: $old);
        $document = new EntityId($review['operation_id']);
        try {
            $service->prepare($request, $document, $review['revision'], true, $review['review_token']);
            self::fail('The reviewed scope cannot be omitted.');
        } catch (ConcurrentModificationException) {
            self::assertSame([], $t->sis->sql->rows('sis_transcript_documents'));
        }
        $receipt = $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            assignment: $old
        );
        $pdf = $service->pdf($request, $document);
        $html = $service->html($request, $document);
        self::assertStringContainsString('Selected program pursuit at preparation', $html);
        self::assertStringContainsString('The selected program pursuit was closed', $html);
        self::assertStringNotContainsString('Fictional next program', $html);
        self::assertStringContainsString('4.000', $html);
        $this->changeProgram($t, $student, 'THIRD');
        self::assertFalse($service->view($request, $document)['academic_changed']);
        self::assertSame($receipt, $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            assignment: $old
        ));
        self::assertSame($pdf, $service->pdf($request, $document));
        self::assertSame($html, $service->html($request, $document));
        $service->reviewDelivery($request, $document, 1, $t->sis->clock->now(), 'Fictional original pickup.');
    }

    public function testAttributionCorrectionInvalidatesPendingPreparationAndDeliveryButPreservesOriginalBytes(): void
    {
        [$t, $request, $student, $old, $next, $credit] = $this->fixture();
        $service = $t->service();
        $review = $service->review($request, assignment: $old);
        $document = new EntityId($review['operation_id']);
        $receipt = $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            assignment: $old
        );
        $html = $service->html($request, $document);
        $stale = $service->review($request, assignment: $old);
        $this->decision($t, $student, $credit, $next, 'correct_attribution');
        $before = $this->facts($t);
        self::assertTrue($service->view($request, $document)['academic_changed']);
        self::assertSame([], $service->review($request, assignment: $old)['snapshot']['credits']);
        self::assertCount(2, $service->review($request, assignment: $next)['snapshot']['credits']);
        foreach (['prepare', 'delivery'] as $action) {
            try {
                if ($action === 'prepare') {
                    $service->prepare(
                        $request,
                        new EntityId($stale['operation_id']),
                        $stale['revision'],
                        true,
                        $stale['review_token'],
                        assignment: $old
                    );
                } else {
                    $service->reviewDelivery($request, $document, 1, $t->sis->clock->now(), 'Fictional pickup.');
                }
                self::fail('Changed ownership must invalidate unaccepted work.');
            } catch (ConcurrentModificationException) {
                self::assertSame($before, $this->facts($t));
            }
        }
        self::assertSame($html, $service->html($request, $document));
        self::assertSame($receipt, $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            assignment: $old
        ));
    }

    public function testAnotherStudentsPursuitAndLostAuthorityCannotBeUsedForASelection(): void
    {
        [$t, $request, $student, $old] = $this->fixture();
        $other = $t->sis->student()->id;
        $foreign = $t->sis->workPursuits()->activePursuit($other);
        $before = $this->facts($t);
        try {
            $t->service()->review($request, assignment: $foreign);
            self::fail('Another student pursuit must be nondisclosing.');
        } catch (RecordNotFoundException) {
            self::assertSame($before, $this->facts($t));
        }
        $person = $t->sis->admissions->student($student)->personId;
        $t->sis->access->actor = $t->sis->admissions->person($person)->ownerUserId;
        $t->sis->access->staff = false;
        $t->sis->access->grants = [];
        $choices = $t->service()->unofficialChoices($student, assignment: $old);
        self::assertSame($old->value, $choices['assignment_id']);
        self::assertNotContains($foreign->value, array_column($choices['pursuits'], 'id'));
        self::assertStringContainsString('4.000', $t->service()->unofficial($student, false, assignment: $old));
        try {
            $t->service()->review($request, assignment: $old);
            self::fail('Selection cannot grant transcript preparation.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $this->facts($t));
        }
        $this->expectException(RecordNotFoundException::class);
        $t->service()->unofficial($student, false, assignment: $foreign);
    }

    public function testCeuCopiesRefuseAcademicPursuitFiltering(): void
    {
        [$t, , $student, $old] = $this->fixture();
        $before = $this->facts($t);
        try {
            $t->service()->unofficial($student, true, assignment: $old);
            self::fail('A CEU copy cannot silently become an academic pursuit copy.');
        } catch (ValidationException) {
            self::assertSame($before, $this->facts($t));
        }
    }

    public function testMissingAttributionDoesNotSilentlyOmitEarlierTransferWork(): void
    {
        [$t, $request, $student, $old] = $this->fixture();
        // Fictional earlier unrecorded transfer, created by the established legacy-source fixture.
        new \TransferAwardFixture($t->sis, $t->campus->cipher, $student, legacy: true);
        $before = $this->facts($t);
        try {
            $t->service()->review($request, assignment: $old);
            self::fail('Unattributed work must not silently disappear.');
        } catch (ValidationException $error) {
            self::assertStringContainsString('pursuit attribution', json_encode($error->errors, JSON_THROW_ON_ERROR));
            self::assertSame($before, $this->facts($t));
        }
    }

    public function testCorruptOwnershipAndExhaustedBudgetsNeverProducePartialResults(): void
    {
        [$t, , $student, $old, , $credit] = $this->fixture();
        $s = $t->sis;
        $source = new TranscriptPursuitSource(
            $s->workPursuitLedger(),
            new SqlStudentRecordRepository($s->sql),
            $s->programStatusLedger()
        );
        $inputs = $s->inputVerifier()->verify($student, new HistoryReadBudget());
        try {
            $source->filter($inputs, $student, $old, new HistoryReadBudget(1, 1));
            self::fail('A shared exhausted allowance cannot return a subset.');
        } catch (HistoryReadLimitException) {
            self::assertCount(2, $inputs->items);
        }
        $s->sql->execute('DELETE FROM sis_work_pursuit_scopes WHERE id = ?', [$credit->value]);
        $this->expectException(CorruptHistoryException::class);
        $source->filter($inputs, $student, $old, new HistoryReadBudget());
    }

    public function testSelectedStandingComesFromTheClosedPursuitInsteadOfTodaysPrimary(): void
    {
        require_once dirname(__DIR__) . '/Support/TranscriptStandingFixture.php';
        $fixture = new \Tests\Support\TranscriptStandingFixture();
        $fixture->policy();
        $t = $fixture->base;
        $student = new EntityId($t->repository->request($fixture->request)['student_id']);
        $old = $t->sis->workPursuits()->activePursuit($student);
        $this->changeProgram($t, $student, 'STANDING.NEXT');
        $service = $t->service();
        self::assertSame([], $service->review($fixture->request)['snapshot']['standing']['periods']);
        $selected = $service->review($fixture->request, assignment: $old)['snapshot'];
        self::assertSame(['PREVIOUS', 'CURRENT'], array_column($selected['standing']['periods'], 'code'));
        self::assertSame('closed', $selected['program_verification']['status']);
    }

    public function testAnUnofficialCopyRefusesOwnershipChangesDuringItsRequiredAudit(): void
    {
        [$t, , $student, $old, $next, $credit] = $this->fixture();
        $rows = $t->sis->sql->rows('sis_academic_credits');
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function (
            $actor,
            string $action
        ) use (
            $t,
            $student,
            $credit,
            $next
        ): void {
            if ($action === 'transcript.unofficial_viewed') {
                $this->decision($t, $student, $credit, $next, 'correct_attribution');
            }
        });
        try {
            $t->service(audit: $audit)->unofficial($student, false, assignment: $old);
            self::fail('A printable copy cannot return the superseded ownership calculation.');
        } catch (ConcurrentModificationException) {
            self::assertSame($rows, $t->sis->sql->rows('sis_academic_credits'));
            self::assertSame([], $t->sis->sql->rows('sis_transcript_documents'));
        }
    }

    public function testRetainedScopeCannotDisagreeWithItsReviewedProgramIdentity(): void
    {
        [$t, $request, , $old, $next] = $this->fixture();
        $service = $t->service();
        $review = $service->review($request, assignment: $old);
        $document = new EntityId($review['operation_id']);
        $service->prepare($request, $document, $review['revision'], true, $review['review_token'], assignment: $old);
        $row = $t->sis->sql->one('sis_transcript_documents', ['id' => $document->value]);
        $cipher = $t->campus->cipher;
        $packet = json_decode($cipher->open($row['encrypted_content']), true, flags: JSON_THROW_ON_ERROR);
        $packet['document']['work_scope']['assignment_id'] = $next->value;
        $t->sis->sql->update('sis_transcript_documents', ['encrypted_content' =>
            $cipher->seal(json_encode($packet, JSON_THROW_ON_ERROR))], ['id' => $document->value]);
        $this->expectException(CorruptHistoryException::class);
        $service->html($request, $document);
    }

    public function testChangedAttributionAtFinalAuditsRollsBackReviewPreviewAndPreparation(): void
    {
        foreach (
            ['transcript.preparation_reviewed', 'transcript.preparation_previewed',
                'transcript.document_prepared'] as $action
        ) {
            [$t, $request, $student, $old, $next, $credit] = $this->fixture();
            $audit = $this->createStub(AuditTrail::class);
            $audit->method('record')->willReturnCallback(function (
                $actor,
                string $name
            ) use (
                $action,
                $t,
                $student,
                $credit,
                $next
            ): void {
                if ($name === $action) {
                    $this->decision($t, $student, $credit, $next, 'correct_attribution');
                }
            });
            $service = $t->service(audit: $audit);
            $review = $action === 'transcript.preparation_reviewed' ? null
            : $service->review($request, assignment: $old);
            $before = $this->facts($t);
            try {
                if ($review === null) {
                    $service->review($request, assignment: $old);
                } elseif ($action === 'transcript.preparation_previewed') {
                    $service->preview(
                        $request,
                        new EntityId($review['operation_id']),
                        $review['revision'],
                        $review['review_token'],
                        assignment: $old
                    );
                } else {
                    $service->prepare(
                        $request,
                        new EntityId($review['operation_id']),
                        $review['revision'],
                        true,
                        $review['review_token'],
                        assignment: $old
                    );
                }
                self::fail('A final audit changed the reviewed ownership.');
            } catch (ConcurrentModificationException) {
                self::assertSame($before, $this->facts($t));
            }
        }
    }
}
