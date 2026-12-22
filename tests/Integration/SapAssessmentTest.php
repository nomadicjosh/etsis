<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\Service\SapAssessmentService;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\SapAssessmentFixture;

final class SapAssessmentTest extends TestCase
{
    private function fixture(): SapAssessmentFixture
    {
        require_once dirname(__DIR__) . '/Support/SapAssessmentFixture.php';
        return new SapAssessmentFixture();
    }
    public function testExactTwoThirdsAndGpaBoundaryAndRetainedCorrectionDoNotChangeMoneyOrStanding(): void
    {
        $f = $this->fixture();
        $s = $f->aid->g->sis;
        $tables = ['sis_student_accounts', 'sis_journals', 'sis_student_standing'];
        $before = array_map($s->sql->rows(...), $tables);
        $m = $f->assessment();
        $id = new EntityId($f->save(null, 0, $f->aid->student, $m)['id']);
        $d = $f->service->show($id)['definition'];
        self::assertSame('standards_met', $d['result']['status']);
        $m['completed_milli'] = 19999;
        $f->save($id, 1, $f->aid->student, $m, "Fictional correction.\nComplete review retained.");
        $r = $f->service->show($id);
        self::assertFalse($r['definition']['result']['pace_met']);
        self::assertSame(20000, $r['history'][0]['definition']['measures']['completed_milli']);
        self::assertCount(2, $r['history']);
        self::assertSame($before, array_map($s->sql->rows(...), $tables));
    }
    public function testAssessmentAndPolicyReadsReportIndependentStaffDuties(): void
    {
        $f = $this->fixture();
        $s = $f->aid->g->sis;
        $id = new EntityId($f->save(null, 0, $f->aid->student, $f->assessment())['id']);
        self::assertTrue($f->service->show($id)['can_evaluate']);
        $staffPage = $f->service->index($f->aid->student);
        self::assertSame($f->aid->student->value, $staffPage['student_id']);
        self::assertTrue($staffPage['can_evaluate']);
        $permission = $s->sql->one('sis_access_permissions', ['name' => 'sis:aid:sap:evaluate']);
        $f->aid->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission['id']),
            false
        );
        $restricted = $f->service->show($id);
        self::assertFalse($restricted['can_evaluate']);
        self::assertFalse($f->service->index($f->aid->student)['can_evaluate']);
        self::assertSame(1, $restricted['version']);
        self::assertTrue($f->service->show($f->policy)['can_manage_policies']);
        $manage = $s->sql->one('sis_access_permissions', ['name' => 'sis:aid:sap:manage']);
        $f->aid->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($manage['id']),
            false
        );
        self::assertFalse($f->service->show($f->policy)['can_manage_policies']);
        self::assertFalse($f->service->index()['can_manage_policies']);
        $f->aid->asOwner();
        self::assertArrayNotHasKey('can_evaluate', $f->service->show($id, 'owner'));
        self::assertArrayNotHasKey('can_evaluate', $f->service->index($f->aid->student, mode: 'owner'));
    }

    public function testAssessmentPageVerifiesTheContinuationAfterAudit(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        require_once dirname(__DIR__) . '/Support/SapAssessmentFixture.php';
        $workflow = new \Tests\Support\WorkflowRecoveryFixture();
        try {
            $f = new SapAssessmentFixture(fixture: $workflow->sis);
            $s = $workflow->sis;
            $student = $f->aid->student;
            $ids = [];
            $template = $s->sql->one('sis_terms', ['id' => $s->term->value]);
            for ($index = 0; $index < 21; $index++) {
                $term = EntityId::generate();
                $s->sql->insert('sis_terms', array_replace($template, [
                    'id' => $term->value, 'code' => 'FICT.' . $index,
                ]));
                $input = array_replace($f->assessment(), ['term_id' => $term->value]);
                $ids[] = $f->save(null, 0, $student, $input)['id'];
            }
            sort($ids);
            $first = $f->service->index($student);
            self::assertSame(array_slice($ids, 0, 20), array_column($first['items'], 'id'));
            self::assertSame($ids[19], $first['next_after']);
            $stream = $s->sql->one('sis_history_streams', ['aggregate_id' => $ids[20]]);
            $event = $s->sql->rows('sis_history_events', ['stream_id' => $stream['id']], 1)[0];
            $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
            $audit->expects(self::once())->method('record')->willReturnCallback(static function (
                EntityId $actor,
                string $action,
                EntityId $subject,
            ) use (
                $s,
                $event,
            ): void {
                $s->audit->record($actor, $action, $subject);
                $s->sql->update('sis_history_events', ['sealed_event' => 'damaged fictional assessment'], [
                    'id' => $event['id'],
                ]);
            });
            $before = $s->sql->rows('sis_audit');
            try {
                $f->make($audit)->index($student);
                self::fail('A damaged assessment provided a continuation.');
            } catch (CorruptHistoryException) {
                self::assertSame($before, $s->sql->rows('sis_audit'));
            }
            $following = $f->service->index($student, new EntityId($ids[19]));
            self::assertSame([$ids[20]], array_column($following['items'], 'id'));
        } finally {
            $workflow->close();
        }
    }
    public function testMaximumFrameFailsWhenRemainingRequirementsCannotFitEvenBeforeLimitIsReached(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $m['attempted_milli'] = 160000;
        $m['completed_milli'] = 110000;
        $m['remaining_milli'] = 20001;
        $id = new EntityId($f->save(null, 0, $f->aid->student, $m)['id']);
        self::assertFalse($f->service->show($id)['definition']['result']['timeframe_met']);
        $m['remaining_milli'] = 20000;
        $f->save($id, 1, $f->aid->student, $m);
        self::assertTrue($f->service->show($id)['definition']['result']['timeframe_met']);
    }
    public function testMissingMeasurementsCannotBePresentedAsMeetingStandardsAndLowGpaFails(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $m['gpa_milli'] = null;
        $id = new EntityId($f->save(null, 0, $f->aid->student, $m)['id']);
        self::assertSame('not_evaluable', $f->service->show($id)['definition']['result']['status']);
        $m['gpa_milli'] = 1999;
        $f->save($id, 1, $f->aid->student, $m);
        self::assertSame('standards_not_met', $f->service->show($id)['definition']['result']['status']);
    }
    public function testRetiredPoliciesAndChangedTermsPreserveAssessmentsAndAllowOriginalCorrections(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $id = new EntityId($f->save(null, 0, $f->aid->student, $m)['id']);
        $p = $f->input;
        $p['minimum_gpa_milli'] = 3000;
        $p['active'] = false;
        $f->save($f->policy, 1, null, $p);
        $f->aid->g->sis->sql->update('sis_terms', ['ends_on' => '2026-12-22'], ['id' => $m['term_id']]);
        self::assertSame(2000, $f->service->show($id)['definition']['policy']['definition']['minimum_gpa_milli']);
        $f->save($id, 1, $f->aid->student, $m);
        self::assertSame('2026-12-20', $f->service->show($id)['definition']['term']['ends_on']);
    }
    public function testDuplicateReviewScopeCannotCreateAnotherRecord(): void
    {
        $f = $this->fixture();
        $f->save(null, 0, $f->aid->student, $f->assessment());
        $this->expectException(ConcurrentModificationException::class);
        $f->save(null, 0, $f->aid->student, $f->assessment());
    }
    public function testCurrentOwnerSeesStandardsAndHistoryButNoStaffReasonsOrReferences(): void
    {
        $f = $this->fixture();
        $id = new EntityId($f->save(null, 0, $f->aid->student, $f->assessment(), 'FICTIONAL.PRIVATE.REASON')['id']);
        $f->aid->asOwner();
        $r = $f->service->show($id, 'owner');
        self::assertSame('standards_met', $r['current']['result']['status']);
        self::assertStringNotContainsString('PRIVATE', json_encode($r, JSON_THROW_ON_ERROR));
        self::assertArrayNotHasKey('definition', $r);
        self::assertCount(1, $f->service->index($f->aid->student, mode: 'owner')['items']);
        $f->aid->g->sis->access->actor = EntityId::generate();
        $this->expectException(AccessDeniedException::class);
        $f->service->show($id, 'owner');
    }
    public function testExpiredChangedAndRetiredUnacceptedReviewsCannotCommit(): void
    {
        foreach (['expired', 'retired', 'identity', 'term', 'authority'] as $case) {
            $f = $this->fixture();
            $s = $f->aid->g->sis;
            $m = $f->assessment();
            $r = $f->service->review(null, 0, $f->aid->student, $m, 'Fictional decision.');
            if ($case === 'expired') {
                $s->clock->time = $s->clock->time->modify('+20 minutes');
            }
            if ($case === 'retired') {
                $p = $f->input;
                $p['active'] = false;
                $f->save($f->policy, 1, null, $p);
            }
            if ($case === 'term') {
                $s->sql->update('sis_terms', ['ends_on' => '2026-12-19'], ['id' => $m['term_id']]);
            }
            if ($case === 'identity') {
                $s->sql->update(
                    'sis_persons',
                    ['owner_user_id' => $s->user()->value],
                    ['id' => $s->admissions->student($f->aid->student)->personId->value]
                );
            }
            if ($case === 'authority') {
                $p = $s->sql->one('sis_access_permissions', ['name' => SapAssessmentService::EVALUATE]);
                $f->aid->g->roles->assign(
                    \Domain\Access\Enum\GrantKind::UserPermission,
                    $s->access->actor,
                    new EntityId($p['id']),
                    false
                );
            }
            try {
                $f->service->confirm(
                    new EntityId($r['proposal']['id']),
                    0,
                    $f->aid->student,
                    $m,
                    'Fictional decision.',
                    new EntityId($r['operation_id']),
                    $r['review_token']
                );
                self::fail('Changed review committed.');
            } catch (ConcurrentModificationException | AccessDeniedException | \InvalidArgumentException) {
                self::assertSame([], $s->sql->rows('sis_sap_assessments', ['kind' => 'student']));
            }
        }
    }
    public function testAssessmentThroughTheBusesReadsBackItsReceiptWithoutRecording(): void
    {
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $f = $this->fixture();
        $buses = new \ServiceBuses($f->service);
        $sql = $f->aid->g->sis->sql;
        $m = $f->assessment();
        $r = $buses->queries()->execute(new \Domain\Aid\Query\ReviewSapAssessmentQuery(
            null,
            0,
            $f->aid->student,
            $m,
            'Fictional decision.',
        ));
        $values = [new EntityId($r['proposal']['id']), 0, $f->aid->student, $m, 'Fictional decision.',
            new EntityId($r['operation_id']), $r['review_token']];
        $audit = count($sql->rows('sis_audit'));
        try {
            $buses->queries()->execute(new \Domain\Aid\Query\RecordedSapAssessmentQuery(...$values));
            self::fail('An unrecorded SAP assessment was read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            self::assertCount($audit, $sql->rows('sis_audit'));
        }
        $buses->commands()->execute(new \Domain\Aid\Command\RecordSapAssessmentCommand(...$values));
        $audit = count($sql->rows('sis_audit'));
        $events = count($sql->rows('sis_history_events'));
        $receipt = $buses->queries()->execute(new \Domain\Aid\Query\RecordedSapAssessmentQuery(...$values));
        self::assertSame(1, $receipt['version']);
        self::assertSame($receipt, $f->service->confirm(...$values));
        self::assertCount($audit, $sql->rows('sis_audit'));
        self::assertCount($events, $sql->rows('sis_history_events'));
        $this->expectException(AccessDeniedException::class);
        $values[4] = 'A different fictional decision.';
        $buses->queries()->execute(new \Domain\Aid\Query\RecordedSapAssessmentQuery(...$values));
    }

    public function testAcceptedRetryRetainsOriginalReceiptAfterExpiryAndNewerCorrections(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $r = $f->service->review(null, 0, $f->aid->student, $m, 'Fictional decision.');
        $confirm = fn() => $f->service->confirm(
            new EntityId($r['proposal']['id']),
            0,
            $f->aid->student,
            $m,
            'Fictional decision.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $receipt = $confirm();
        $id = new EntityId($receipt['id']);
        $next = $m;
        $next['gpa_milli'] = 3100;
        $f->save($id, 1, $f->aid->student, $next);
        $f->aid->g->sis->clock->time = $f->aid->g->sis->clock->time->modify('+2 hours');
        self::assertSame($receipt, $confirm());
        self::assertSame(3100, $f->service->show($id)['definition']['measures']['gpa_milli']);
    }
    public function testInvalidPoliciesAndIncompleteOrPrematureReviewsAreRejectedWithoutEvents(): void
    {
        $f = $this->fixture();
        $s = $f->aid->g->sis;
        $before = $s->sql->rows('sis_history_events');
        foreach (
            ['timeframe', 'pace', 'zero', 'negative',
             'attestation', 'future', 'premature', 'completed',
             'precision'] as $case
        ) {
            $p = $f->input;
            $m = $f->assessment();
            $policy = in_array($case, ['timeframe', 'pace', 'zero', 'negative'], true);
            if ($case === 'timeframe') {
                $p['maximum_numerator'] = 4;
            }
            if ($case === 'pace') {
                $p['pace_numerator'] = 4;
            }
            if ($case === 'zero') {
                $p['program_length_milli'] = 0;
            }
            if ($case === 'negative') {
                $p['minimum_gpa_milli'] = -1;
            }
            if ($case === 'attestation') {
                $m['complete_review'] = false;
            }
            if ($case === 'future') {
                $m['evaluated_on'] = '2026-12-22';
            }
            if ($case === 'premature') {
                $m['evaluated_on'] = '2026-12-19';
            }
            if ($case === 'completed') {
                $m['completed_milli'] = 30001;
            }
            if ($case === 'precision') {
                $m['gpa_milli'] = 2.001;
            }
            try {
                $f->service->review(
                    null,
                    0,
                    $policy ? null : $f->aid->student,
                    $policy ? $p : $m,
                    'Fictional invalid review.'
                );
                self::fail('Invalid SAP input passed.');
            } catch (\InvalidArgumentException) {
                self::assertSame($before, $s->sql->rows('sis_history_events'));
            }
        }
    }
    public function testAFirstVoidAndAChangedMeasurementVoidAreRejectedButZeroAttemptsStayUnknown(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $m['voided'] = true;
        try {
            $f->service->review(null, 0, $f->aid->student, $m, 'Fictional invalid first void.');
            self::fail('A nonexistent assessment was voided.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $f->aid->g->sis->sql->rows('sis_sap_assessments', ['kind' => 'student']));
        }
        $m['voided'] = false;
        $m['attempted_milli'] = 0;
        $m['completed_milli'] = 0;
        $id = new EntityId($f->save(null, 0, $f->aid->student, $m)['id']);
        self::assertSame('not_evaluable', $f->service->show($id)['definition']['result']['status']);
        $m['voided'] = true;
        $m['gpa_milli'] = 2300;
        $this->expectException(\InvalidArgumentException::class);
        $f->service->review($id, 1, $f->aid->student, $m, 'Fictional invalid changed-fact void.');
    }
    public function testAnotherStudentsPursuitAndNoncurrentUnretainedPolicyCannotBeUsed(): void
    {
        $f = $this->fixture();
        $s = $f->aid->g->sis;
        $other = $s->student($s->user());
        try {
            $f->service->review(null, 0, $other->id, $f->assessment(), 'Fictional mismatched pursuit.');
            self::fail('Another pursuit passed.');
        } catch (AccessDeniedException) {
            self::assertSame([], $s->sql->rows('sis_sap_assessments', ['kind' => 'student']));
        }
        $p = $f->input;
        $p['minimum_gpa_milli'] = 2100;
        $f->save($f->policy, 1, null, $p);
        $this->expectException(\InvalidArgumentException::class);
        $f->service->review(null, 0, $f->aid->student, $f->assessment(), 'Fictional old policy.');
    }
    public function testReasonedVoidRetainsExactOriginalMeasurementsAndAReviewedReplacementKeepsBoth(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $id = new EntityId($f->save(null, 0, $f->aid->student, $m)['id']);
        $m['voided'] = true;
        $f->save($id, 1, $f->aid->student, $m, 'Fictional mistaken period association.');
        $r = $f->service->show($id);
        self::assertSame('voided', $r['definition']['result']['status']);
        self::assertSame($r['history'][0]['definition']['measures'], $r['definition']['measures']);
        $f->aid->asOwner();
        self::assertSame('voided', $f->service->show($id, 'owner')['current']['result']['status']);
        $f->aid->asStaff();
        $m['voided'] = false;
        $m['gpa_milli'] = 2300;
        $f->save($id, 2, $f->aid->student, $m, 'Fictional reviewed replacement.');
        $r = $f->service->show($id);
        self::assertCount(3, $r['history']);
        self::assertSame('voided', $r['history'][1]['definition']['result']['status']);
        self::assertSame('standards_met', $r['definition']['result']['status']);
    }
    public function testCorruptHeaderFailsClosed(): void
    {
        $f = $this->fixture();
        $f->aid->g->sis->sql->update('sis_sap_assessments', ['name' => 'Damaged'], ['id' => $f->policy->value]);
        $this->expectException(CorruptHistoryException::class);
        $f->service->show($f->policy);
    }
    public function testFinalAuditFailureAndSourceChangesRollBackEventAndProjection(): void
    {
        foreach (['failure', 'expiry', 'term', 'authority'] as $case) {
            $f = $this->fixture();
            $s = $f->aid->g->sis;
            $audit = new class ($s, $case) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(private \SisFixture $s, private string $case)
                {
                }
                public function forSubject(EntityId $subject): array
                {
                    return [];
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if ($action !== 'sap_assessment.recorded') {
                        return;
                    }
                    if ($this->case === 'failure') {
                        throw new \RuntimeException('Fictional audit failure.');
                    }
                    if ($this->case === 'expiry') {
                        $this->s->clock->time = $this->s->clock->time->modify('+20 minutes');
                    }
                    if ($this->case === 'term') {
                        $this->s->sql->update(
                            'sis_terms',
                            ['ends_on' => '2026-12-19'],
                            ['id' => $this->s->term->value]
                        );
                    }
                    if ($this->case === 'authority') {
                        $this->s->sql->execute(
                            'DELETE FROM sis_access_user_permissions WHERE user_id = ?',
                            [$actor->value]
                        );
                    }
                }
            };
            $f->service = $f->make($audit);
            $before = $s->sql->rows('sis_history_events');
            try {
                $f->save(null, 0, $f->aid->student, $f->assessment());
                self::fail('Final fence failed.');
            } catch (\RuntimeException | AccessDeniedException | ConcurrentModificationException) {
                self::assertSame($before, $s->sql->rows('sis_history_events'));
                self::assertSame([], $s->sql->rows('sis_sap_assessments', ['kind' => 'student']));
            }
        }
    }
}
