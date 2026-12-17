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
        $prior = $service->review($request, assignments: [$old->value])['snapshot'];
        $current = $service->review($request, assignments: [$next->value])['snapshot'];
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
        $review = $service->review($request, assignments: [$old->value]);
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
            assignments: [$old->value]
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
            assignments: [$old->value]
        ));
        self::assertSame($pdf, $service->pdf($request, $document));
        self::assertSame($html, $service->html($request, $document));
        $service->reviewDelivery($request, $document, 1, $t->sis->clock->now(), 'Fictional original pickup.');
    }

    public function testAttributionCorrectionInvalidatesPendingPreparationAndDeliveryButPreservesOriginalBytes(): void
    {
        [$t, $request, $student, $old, $next, $credit] = $this->fixture();
        $service = $t->service();
        $review = $service->review($request, assignments: [$old->value]);
        $document = new EntityId($review['operation_id']);
        $receipt = $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            assignments: [$old->value]
        );
        $html = $service->html($request, $document);
        $stale = $service->review($request, assignments: [$old->value]);
        $this->decision($t, $student, $credit, $next, 'correct_attribution');
        $before = $this->facts($t);
        self::assertTrue($service->view($request, $document)['academic_changed']);
        self::assertSame([], $service->review($request, assignments: [$old->value])['snapshot']['credits']);
        self::assertCount(2, $service->review($request, assignments: [$next->value])['snapshot']['credits']);
        foreach (['prepare', 'delivery'] as $action) {
            try {
                if ($action === 'prepare') {
                    $service->prepare(
                        $request,
                        new EntityId($stale['operation_id']),
                        $stale['revision'],
                        true,
                        $stale['review_token'],
                        assignments: [$old->value]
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
            assignments: [$old->value]
        ));
    }

    public function testAnotherStudentsPursuitAndLostAuthorityCannotBeUsedForASelection(): void
    {
        [$t, $request, $student, $old] = $this->fixture();
        $other = $t->sis->student()->id;
        $foreign = $t->sis->workPursuits()->activePursuit($other);
        $before = $this->facts($t);
        try {
            $t->service()->review($request, assignments: [$foreign->value]);
            self::fail('Another student pursuit must be nondisclosing.');
        } catch (RecordNotFoundException) {
            self::assertSame($before, $this->facts($t));
        }
        $person = $t->sis->admissions->student($student)->personId;
        $t->sis->access->actor = $t->sis->admissions->person($person)->ownerUserId;
        $t->sis->access->staff = false;
        $t->sis->access->grants = [];
        $choices = $t->service()->unofficialChoices($student, staff: false, assignments: [$old->value]);
        self::assertSame($old->value, $choices['assignment_ids'][0]);
        self::assertNotContains($foreign->value, array_column($choices['pursuits'], 'id'));
        self::assertStringContainsString(
            '4.000',
            $t->service()->unofficial($student, staff: false, ceu: false, assignments: [$old->value])
        );
        try {
            $t->service()->review($request, assignments: [$old->value]);
            self::fail('Selection cannot grant transcript preparation.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $this->facts($t));
        }
        $this->expectException(RecordNotFoundException::class);
        $t->service()->unofficial($student, staff: false, ceu: false, assignments: [$foreign->value]);
    }

    public function testCeuCopiesRefuseAcademicPursuitFiltering(): void
    {
        [$t, , $student, $old] = $this->fixture();
        $before = $this->facts($t);
        try {
            $t->service()->unofficial($student, staff: true, ceu: true, assignments: [$old->value]);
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
            $t->service()->review($request, assignments: [$old->value]);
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
            $source->filter($inputs, $student, [$old->value], new HistoryReadBudget(1, 1));
            self::fail('A shared exhausted allowance cannot return a subset.');
        } catch (HistoryReadLimitException) {
            self::assertCount(2, $inputs->items);
        }
        $s->sql->execute('DELETE FROM sis_work_pursuit_scopes WHERE id = ?', [$credit->value]);
        $this->expectException(CorruptHistoryException::class);
        $source->filter($inputs, $student, [$old->value], new HistoryReadBudget());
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
        $selected = $service->review($fixture->request, assignments: [$old->value])['snapshot'];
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
            $t->service(audit: $audit)->unofficial($student, staff: true, ceu: false, assignments: [$old->value]);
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
        $review = $service->review($request, assignments: [$old->value]);
        $document = new EntityId($review['operation_id']);
        $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            assignments: [$old->value]
        );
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
            : $service->review($request, assignments: [$old->value]);
            $before = $this->facts($t);
            try {
                if ($review === null) {
                    $service->review($request, assignments: [$old->value]);
                } elseif ($action === 'transcript.preparation_previewed') {
                    $service->preview(
                        $request,
                        new EntityId($review['operation_id']),
                        $review['revision'],
                        $review['review_token'],
                        assignments: [$old->value]
                    );
                } else {
                    $service->prepare(
                        $request,
                        new EntityId($review['operation_id']),
                        $review['revision'],
                        true,
                        $review['review_token'],
                        assignments: [$old->value]
                    );
                }
                self::fail('A final audit changed the reviewed ownership.');
            } catch (ConcurrentModificationException) {
                self::assertSame($before, $this->facts($t));
            }
        }
    }

    public function testExplicitGroupIncludesTheUnionOnceAndDoesNotAdoptAnotherPursuit(): void
    {
        [$t, $request, $student, $old, $next, $oldCredit, $nextCredit] = $this->fixture();
        $this->decision($t, $student, $oldCredit, $next, 'approve_reuse');
        $this->changeProgram($t, $student, 'OUTSIDE');
        $section = $t->sis->section(20, 0);
        $t->sis->service->register($student, $section->id, true);
        $this->grade($t, $student, $section->id, 'B');
        $before = $this->facts($t);
        $service = $t->service();
        $ids = [$next->value, $old->value];
        $review = $service->review($request, assignments: $ids);
        $snapshot = $review['snapshot'];
        self::assertArrayNotHasKey('program', $snapshot);
        self::assertCount(2, $snapshot['programs']);
        self::assertEqualsCanonicalizing(
            [$oldCredit->value, $nextCredit->value],
            array_column($snapshot['credits'], 'id')
        );
        self::assertEqualsCanonicalizing($ids, array_column($snapshot['credits'], 'pursuit_id'));
        self::assertSame(6000, $snapshot['totals']['completed_milli']);
        self::assertSame(3500, $snapshot['totals']['gpa_milli']);
        self::assertCount(3, $service->review($request)['snapshot']['credits']);
        self::assertSame($before, $this->facts($t));
        $document = new EntityId($review['operation_id']);
        $receipt = $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            assignments: $ids
        );
        $html = $service->html($request, $document);
        $pdf = $service->pdf($request, $document);
        self::assertStringContainsString('Selected program pursuits', $html);
        self::assertStringContainsString('Original program pursuit', $html);
        self::assertStringNotContainsString('OUTSIDE', $html);
        self::assertSame($receipt, $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            assignments: array_reverse($ids)
        ));
        self::assertFalse($service->view($request, $document)['academic_changed']);
        self::assertSame($pdf, $service->pdf($request, $document));
        $service->reviewDelivery($request, $document, 1, $t->sis->clock->now(), 'Fictional grouped pickup.');
        $this->expectException(ConcurrentModificationException::class);
        $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            assignments: [$old->value]
        );
    }

    public function testGroupingKeepsStandingSeparateAndRetainsEachPresentationAtTheOriginalCutoff(): void
    {
        require_once dirname(__DIR__) . '/Support/TranscriptStandingFixture.php';
        $fixture = new \Tests\Support\TranscriptStandingFixture();
        $fixture->policy('effective_at_cutoff', false);
        $t = $fixture->base;
        $old = $fixture->pursuit;
        $next = $this->changeProgram($t, $fixture->student, 'STANDING.NEXT');
        $future = $fixture->rows[2];
        $fixture->pursuit = $next;
        $current = $fixture->rows[1];
        $current['id'] = EntityId::generate()->value;
        $fixture->rows = [$current];
        $fixture->standing();
        $service = $t->service();
        $ids = [$next->value, $old->value];
        $review = $service->review($fixture->request, assignments: $ids);
        $standing = $review['snapshot']['standing'];
        self::assertArrayNotHasKey('periods', $standing);
        self::assertCount(2, $standing['pursuits']);
        foreach ($standing['pursuits'] as $member) {
            self::assertSame($member['assignment_id'], $member['standing']['pursuit_id']);
            self::assertSame(['CURRENT'], array_column($member['standing']['periods'], 'code'));
            self::assertFalse($member['standing']['presentation']['show_dates']);
        }
        $document = new EntityId($review['operation_id']);
        $service->prepare(
            $fixture->request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            assignments: $ids
        );
        $html = $service->html($fixture->request, $document);
        self::assertSame(2, substr_count($html, 'class="academic-standing"'));
        self::assertStringNotContainsString('2026-08-01', $html);
        $future['id'] = EntityId::generate()->value;
        $fixture->rows[] = $future;
        $fixture->standing();
        self::assertFalse($service->view($fixture->request, $document)['academic_changed']);
        self::assertSame($html, $service->html($fixture->request, $document));
        $service->reviewDelivery($fixture->request, $document, 1, $t->sis->clock->now(), 'Fictional cutoff pickup.');
    }

    public function testInvalidOrForeignGroupSelectionsNeverReturnAPartialCopy(): void
    {
        [$t, $request, , $old] = $this->fixture();
        $before = $this->facts($t);
        $service = $t->service();
        foreach (
            [[$old->value, $old->value], ['not-a-pursuit'], [null], ['named' => $old->value],
            array_map(static fn(): string => EntityId::generate()->value, range(1, 21))] as $ids
        ) {
            try {
                $service->review($request, assignments: $ids);
                self::fail('An invalid explicit selection must be refused.');
            } catch (\InvalidArgumentException) {
                self::assertSame($before, $this->facts($t));
            }
        }
        $other = $t->sis->student()->id;
        $foreign = $t->sis->workPursuits()->activePursuit($other);
        $this->expectException(RecordNotFoundException::class);
        $service->review($request, assignments: [$old->value, $foreign->value]);
    }

    public function testMovingOwnershipWithinAGroupStillInvalidatesItsSourceProofWithoutChangingGrades(): void
    {
        [$t, $request, $student, $old, $next, $credit] = $this->fixture();
        $service = $t->service();
        $ids = [$old->value, $next->value];
        $review = $service->review($request, assignments: $ids);
        $document = new EntityId($review['operation_id']);
        $service->prepare($request, $document, $review['revision'], true, $review['review_token'], assignments: $ids);
        $html = $service->html($request, $document);
        $before = $t->sis->sql->rows('sis_academic_credits');
        $this->decision($t, $student, $credit, $next, 'correct_attribution');
        self::assertSame($before, $t->sis->sql->rows('sis_academic_credits'));
        self::assertTrue($service->view($request, $document)['academic_changed']);
        $fresh = $service->review($request, assignments: $ids)['snapshot'];
        self::assertSame($review['snapshot']['totals'], $fresh['totals']);
        self::assertSame([$next->value], array_values(array_unique(array_column($fresh['credits'], 'pursuit_id'))));
        self::assertSame($html, $service->html($request, $document));
        $this->expectException(ConcurrentModificationException::class);
        $service->reviewDelivery($request, $document, 1, $t->sis->clock->now(), 'Fictional stale grouped pickup.');
    }

    public function testOnlyACommonRetainedLevelCanQualifyAGroupedCopyForLevelRestrictedChoices(): void
    {
        require_once dirname(__DIR__) . '/Support/ProgramPublicationFixture.php';
        $t = new TranscriptFixture();
        $s = $t->sis;
        $publication = new \ProgramPublicationFixture($s);
        $year = $publication->calendar->year(2024);
        $levels = new \Infrastructure\Persistence\Repository\SqlClassificationRepository($s->sql);
        $undergraduate = new \Domain\Catalog\ValueObject\ClassificationSnapshot(
            EntityId::generate(),
            'UG',
            'Undergraduate'
        );
        $graduate = new \Domain\Catalog\ValueObject\ClassificationSnapshot(EntityId::generate(), 'GR', 'Graduate');
        foreach ([$undergraduate, $graduate] as $level) {
            $levels->save(\Domain\Catalog\Enum\ClassificationKind::AcademicLevel, $level, true, true);
        }
        $programs = [$s->program, EntityId::generate(), EntityId::generate()];
        foreach ($programs as $i => $program) {
            if ($i > 0) {
                $s->sql->insert('sis_programs', ['id' => $program->value, 'code' => 'FICT' . $i,
                    'title' => 'Fictional program ' . $i]);
            }
            $draft = $publication->service->draft($program);
            $publication->service->save(
                $program,
                'FICT' . $i,
                'Fictional program ' . $i,
                'Fictional retained program definition.',
                null,
                $i === 2 ? $graduate->id : $undergraduate->id,
                null,
                $draft['revision']
            );
            $review = $publication->service->review($program, new EntityId($year['id']), 'Fictional reviewed program.');
            $publication->service->publish($program, $review['review_token']);
        }
        $term = new EntityId($year['terms'][0]['id']);
        $person = $s->legacyPerson($s->user(), 'Fictional', 'Grouped Student');
        $application = $s->legacyApplication($person->id, $programs[0], $term);
        $s->legacyAdmissionDecision($application->id, true);
        $student = $s->matriculate($application->id);
        $first = $s->workPursuits()->activePursuit($student->id);
        $second = $s->assignProgram($student->id, $programs[1], $term);
        $third = $s->assignProgram($student->id, $programs[2], $term);
        $request = EntityId::generate();
        $staff = $s->access->actor;
        $s->access->actor = $person->ownerUserId;
        $t->campus->service->requestTranscript($request, $student->id, 'pickup', '');
        $s->access->actor = $staff;
        $service = $t->service();
        $same = $service->review($request, assignments: [$first->value, $second->value]);
        self::assertSame($undergraduate->describe(), $same['layout_scope']['academic_level']);
        $mixed = $service->review($request, assignments: [$first->value, $third->value]);
        self::assertNull($mixed['layout_scope']['academic_level']);
        $s->sql->update(
            'sis_program_details',
            ['academic_level_id' => $graduate->id->value],
            ['id' => $programs[1]->value]
        );
        self::assertSame($same['snapshot'], $service->review(
            $request,
            assignments: [$first->value, $second->value]
        )['snapshot']);
        self::assertSame($undergraduate->describe(), $service->review(
            $request,
            assignments: [$first->value, $second->value]
        )['layout_scope']['academic_level']);
    }

    public function testRetainedGroupsCannotSubstituteMembersOrStandingWithAnotherPursuit(): void
    {
        require_once dirname(__DIR__) . '/Support/TranscriptStandingFixture.php';
        $fixture = new \Tests\Support\TranscriptStandingFixture();
        $fixture->policy();
        $t = $fixture->base;
        $next = $this->changeProgram($t, $fixture->student, 'GROUP.NEXT');
        $service = $t->service();
        $review = $service->review($fixture->request, assignments: [$fixture->pursuit->value, $next->value]);
        $document = new EntityId($review['operation_id']);
        $service->prepare(
            $fixture->request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            assignments: [$fixture->pursuit->value, $next->value]
        );
        $row = $t->sis->sql->one('sis_transcript_documents', ['id' => $document->value]);
        $cipher = $t->campus->cipher;
        $original = json_decode($cipher->open($row['encrypted_content']), true, flags: JSON_THROW_ON_ERROR);
        $refused = 0;
        foreach (['member', 'standing', 'duplicate', 'ambiguous', 'unscoped'] as $change) {
            $packet = $original;
            if ($change === 'member') {
                $packet['document']['programs'] = array_reverse($packet['document']['programs']);
            } elseif ($change === 'standing') {
                array_pop($packet['document']['standing']['pursuits']);
            } elseif ($change === 'duplicate') {
                $ids = &$packet['document']['work_scope']['assignment_ids'];
                $ids[1] = $ids[0];
                unset($ids);
            } elseif ($change === 'ambiguous') {
                $packet['document']['program'] = $packet['document']['programs'][0]['program'];
            } else {
                unset($packet['document']['work_scope'], $packet['document']['standing']);
            }
            $t->sis->sql->update('sis_transcript_documents', ['encrypted_content' =>
                $cipher->seal(json_encode($packet, JSON_THROW_ON_ERROR))], ['id' => $document->value]);
            try {
                $service->html($fixture->request, $document);
                self::fail('Inconsistent protected group metadata must refuse original output.');
            } catch (CorruptHistoryException) {
                ++$refused;
            }
        }
        self::assertSame(5, $refused);
        $t->sis->sql->update(
            'sis_transcript_documents',
            ['encrypted_content' => $row['encrypted_content']],
            ['id' => $document->value]
        );
        self::assertSame($original['html'], $service->html($fixture->request, $document));
    }
}
