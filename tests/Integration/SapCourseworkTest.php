<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\SapCourseworkFixture;

final class SapCourseworkTest extends TestCase
{
    private function fixture(bool $grade = true): SapCourseworkFixture
    {
        require_once dirname(__DIR__) . '/Support/SapCourseworkFixture.php';
        return new SapCourseworkFixture($grade);
    }

    public function testActualRecordedWorkProducesRetainedMeasurementsWithoutFinancialEffects(): void
    {
        $f = $this->fixture();
        $s = $f->sap->aid->g->sis;
        $money = [$s->sql->rows('sis_journals'), $s->sql->rows('sis_student_accounts')];
        $e = $f->preview();
        self::assertSame(3000, $e['totals']['attempted_milli']);
        self::assertSame(3000, $e['totals']['completed_milli']);
        self::assertSame(4000, $e['totals']['gpa_milli']);
        $id = new EntityId($f->sap->save(null, 0, $f->sap->aid->student, $f->assessment())['id']);
        $r = $f->sap->service->show($id);
        self::assertSame(
            \Domain\Finance\ValueObject\LedgerSchema::hash($e),
            \Domain\Finance\ValueObject\LedgerSchema::hash($r['definition']['coursework'])
        );
        self::assertTrue($f->sap->service->recordedSourcesCurrent($r['definition']));
        self::assertSame($money, [$s->sql->rows('sis_journals'), $s->sql->rows('sis_student_accounts')]);
        $s->clock->time = $s->clock->time->modify('+1 day');
        self::assertTrue($f->sap->service->show($id)['coursework_current']);
        $f->sap->aid->asOwner();
        $owner = json_encode($f->sap->service->show($id, 'owner'), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('source_hash', $owner);
        self::assertStringNotContainsString('references', $owner);
        self::assertStringNotContainsString('scale_id', $owner);
        self::assertStringNotContainsString('FICTIONAL.PRIVATE', $owner);
    }

    public function testEndedUngradedWorkIsNotSilentlyTreatedAsAnIncompleteOrZeroGpa(): void
    {
        $f = $this->fixture(false);
        $this->expectException(\InvalidArgumentException::class);
        $f->preview();
    }

    public function testExplicitIncompleteAndFailureKeepAttemptsWhileUndefinedGpaIsNotZero(): void
    {
        foreach (['I' => null, 'F' => 0] as $grade => $gpa) {
            $f = $this->fixture(false);
            $f->grade($grade, 0);
            $e = $f->preview();
            self::assertSame(3000, $e['totals']['attempted_milli']);
            self::assertSame(0, $e['totals']['completed_milli']);
            self::assertSame($gpa, $e['totals']['gpa_milli']);
        }
    }

    public function testAcceptedProgramTransferHoursCountOnBothSidesWithoutEnteringInstitutionalGpa(): void
    {
        $f = $this->fixture();
        $s = $f->sap->aid->g->sis;
        require_once dirname(__DIR__) . '/Support/TransferAwardFixture.php';
        new \TransferAwardFixture($s, $s->dropCipher, $f->sap->aid->student);
        $totals = $f->preview()['totals'];
        self::assertSame(6000, $totals['attempted_milli']);
        self::assertSame(6000, $totals['completed_milli']);
        self::assertSame(3000, $totals['transfer_milli']);
        self::assertSame(4000, $totals['gpa_milli']);
        self::assertSame(3000, $totals['gpa_credits_milli']);
    }

    public function testLaterUngradedEnrollmentIsShownButDoesNotInvalidateAnEarlierPeriodCalculation(): void
    {
        $f = $this->fixture();
        $s = $f->sap->aid->g->sis;
        $original = $f->preview();
        $term = $s->term;
        $next = EntityId::generate();
        $s->sql->insert('sis_terms', array_replace(
            $s->sql->one('sis_terms', ['id' => $term->value]),
            ['id' => $next->value, 'code' => 'FICT.NEXT', 'starts_on' => '2027-01-05',
            'ends_on' => '2027-05-20',
            'add_drop_ends_on' => '2027-01-20']
        ));
        $s->sql->insert('sis_reg_windows', array_replace(
            $s->sql->one('sis_reg_windows', ['term_id' => $term->value]),
            ['id' => EntityId::generate()->value, 'term_id' => $next->value,
            'opens_at' => '2026-08-01 00:00:00',
            'closes_at' => '2027-01-20 23:59:59']
        ));
        $s->term = $next;
        $section = $s->section(fee: 0);
        $s->service->register($f->sap->aid->student, $section->id);
        $s->term = $term;
        $after = $f->preview();
        self::assertCount(2, $after['rows']);
        self::assertContains('future_period', array_column($after['rows'], 'disposition'));
        self::assertSame($original['source_hash'], $after['source_hash']);
        self::assertSame($original['totals'], $after['totals']);
    }

    public function testChangedCourseworkInvalidatesAReviewedAssessmentAndPreservesEarlierMeasurements(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $student = $f->sap->aid->student;
        $r = $f->sap->service->review(null, 0, $student, $m, 'Fictional reviewed source totals.');
        $f->grade('F', 1);
        try {
            $f->sap->service->confirm(
                new EntityId($r['proposal']['id']),
                0,
                $student,
                $m,
                'Fictional reviewed source totals.',
                new EntityId($r['operation_id']),
                $r['review_token']
            );
            self::fail('A changed source was accepted.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertNull($f->sap->ledger->load(new EntityId($r['proposal']['id'])));
        }
        $id = new EntityId($f->sap->save(null, 0, $student, $f->assessment())['id']);
        $f->grade('A', 2);
        $old = $f->sap->service->show($id);
        self::assertFalse($old['coursework_current']);
        self::assertSame(0, $old['definition']['measures']['gpa_milli']);
        $f->sap->save($id, 1, $student, $f->assessment());
        $new = $f->sap->service->show($id);
        self::assertTrue($new['coursework_current']);
        self::assertSame(0, $new['history'][0]['definition']['measures']['gpa_milli']);
        self::assertSame(4000, $new['definition']['measures']['gpa_milli']);
    }

    public function testStaffCannotAlterCalculatedTotalsOrSkipSourceQualification(): void
    {
        foreach (
            ['attempted_milli' => 9990, 'gpa_milli' => 2000, 'source_qualified' => false,
            'evaluated_on' => '2026-12-20'] as $key => $bad
        ) {
            $f = $this->fixture();
            $m = array_replace($f->assessment(), [$key => $bad]);
            try {
                $f->sap->save(null, 0, $f->sap->aid->student, $m);
                self::fail('Unqualified or overridden calculated totals were accepted.');
            } catch (\InvalidArgumentException) {
                self::assertCount(0, $f->sap->aid->g->sis->sql->rows('sis_sap_assessments', ['kind' => 'student']));
            }
        }
    }

    public function testVoidsRetainTheExactOriginalSourcesAfterAnAcademicCorrection(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $id = new EntityId($f->sap->save(null, 0, $f->sap->aid->student, $m)['id']);
        $before = $f->sap->service->show($id)['definition']['coursework'];
        $f->grade('F', 1);
        $m['voided'] = true;
        $f->sap->save($id, 1, $f->sap->aid->student, $m);
        $after = $f->sap->service->show($id);
        self::assertTrue($after['definition']['voided']);
        self::assertSame($before, $after['definition']['coursework']);
        self::assertSame('A', $after['history'][0]['definition']['coursework']['rows'][0]['grade']['code']);
    }

    public function testIdenticalGradingRepublicationsAreAcceptedWhileChangedPoliciesAreRefused(): void
    {
        $f = $this->fixture();
        $s = $f->sap->aid->g->sis;
        $s->gradeScale(\Tests\Support\SapCourseworkFixture::grades());
        $section = $s->section(fee: 0);
        $s->clock->time = new \DateTimeImmutable('2026-08-20T12:00:00Z');
        $s->service->register($f->sap->aid->student, $section->id);
        $s->clock->time = new \DateTimeImmutable('2026-12-21T12:00:00Z');
        $original = $f->section;
        $f->section = $section->id;
        $f->grade('A', 0);
        self::assertSame(4000, $f->preview()['totals']['gpa_milli']);
        $s->gradeScale(\Tests\Support\SapCourseworkFixture::grades(3000));
        $next = $s->section(fee: 0);
        $s->clock->time = new \DateTimeImmutable('2026-08-20T12:00:00Z');
        $s->service->register($f->sap->aid->student, $next->id);
        $s->clock->time = new \DateTimeImmutable('2026-12-21T12:00:00Z');
        $f->section = $next->id;
        $f->grade('A', 0);
        $f->section = $original;
        $this->expectException(\InvalidArgumentException::class);
        $f->preview();
    }

    public function testCurrentSqlEvaluationDutyAndCanonicalStudentOwnershipAreRequired(): void
    {
        $f = $this->fixture();
        $s = $f->sap->aid->g->sis;
        $p = $s->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\SapAssessmentService::EVALUATE]);
        $f->sap->aid->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($p['id']),
            false
        );
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $f->preview();
    }

    public function testRequiredFinalAuditSourceChangeAuthorityLossAndExpiryRollBackAcceptance(): void
    {
        foreach (['audit', 'source', 'authority', 'expiry'] as $failure) {
            $f = $this->fixture();
            $s = $f->sap->aid->g->sis;
            $m = $f->assessment();
            $audit = new class ($f, $failure) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(private SapCourseworkFixture $fixture, private string $failure)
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
                    $s = $this->fixture->sap->aid->g->sis;
                    if ($this->failure === 'audit') {
                        throw new \RuntimeException('Fictional required audit failure.');
                    }
                    if ($this->failure === 'source') {
                        $this->fixture->grade('F', 1);
                    } elseif ($this->failure === 'authority') {
                        $s->sql->execute('DELETE FROM sis_access_user_permissions WHERE user_id = ?', [$actor->value]);
                    } else {
                        $s->clock->time = $s->clock->time->modify('+21 minutes');
                    }
                }
            };
            $service = $f->sap->make($audit);
            $r = $service->review(null, 0, $f->sap->aid->student, $m, 'Fictional source-qualified review.');
            $before = $s->sql->rows('sis_history_events');
            try {
                $service->confirm(
                    new EntityId($r['proposal']['id']),
                    0,
                    $f->sap->aid->student,
                    $m,
                    'Fictional source-qualified review.',
                    new EntityId($r['operation_id']),
                    $r['review_token']
                );
                self::fail('A changed final acceptance boundary committed.');
            } catch (
                \RuntimeException | \Domain\Shared\Exception\AccessDeniedException |
                \Domain\Shared\Exception\ConcurrentModificationException
            ) {
                self::assertSame($before, $s->sql->rows('sis_history_events'));
                self::assertNull($f->sap->ledger->load(new EntityId($r['proposal']['id'])));
            }
        }
    }

    public function testAnAcceptedOriginalRetrySurvivesSourceCorrectionAndExpiryWithoutRewritingFacts(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $service = $f->sap->service;
        $student = $f->sap->aid->student;
        $r = $service->review(null, 0, $student, $m, 'Fictional original measured decision.');
        $args = [new EntityId($r['proposal']['id']), 0, $student, $m, 'Fictional original measured decision.',
            new EntityId($r['operation_id']), $r['review_token']];
        $receipt = $service->confirm(...$args);
        $f->grade('F', 1);
        $s = $f->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+1 day');
        $before = $s->sql->rows('sis_history_events');
        self::assertSame($receipt, $service->confirm(...$args));
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertSame(4000, $service->show($args[0])['definition']['measures']['gpa_milli']);
    }

    public function testChangedAcademicSourcesBlockAnOutcomeUntilTheAssessmentIsActuallyCorrected(): void
    {
        $f = $this->fixture();
        $sap = $f->sap;
        $s = $sap->aid->g->sis;
        $id = new EntityId($sap->save(null, 0, $sap->aid->student, $f->assessment())['id']);
        $p = $s->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\SapOutcomeService::DECIDE]);
        $sap->aid->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($p['id']),
            true
        );
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $service = new \Domain\Aid\Service\SapOutcomeService(
            new \Domain\Aid\Service\SapOutcomeLedger(
                new \Infrastructure\Persistence\Repository\SqlSapOutcomeRepository($s->sql),
                $history
            ),
            $sap->ledger,
            $sap->service,
            $s->admissions,
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql),
            $s->programStatusLedger(),
            $s->access,
            $sap->aid->g->roles,
            $s->transactions,
            $s->audit,
            $s->clock,
            new \Domain\Shared\Service\ReviewProof($s->dropCipher, $s->clock)
        );
        $next = EntityId::generate();
        $s->sql->insert('sis_terms', array_replace(
            $s->sql->one('sis_terms', ['id' => $s->term->value]),
            ['id' => $next->value, 'code' => 'FICT.NEXT', 'starts_on' => '2027-01-05', 'ends_on' => '2027-05-20']
        ));
        $d = ['kind' => 'decision', 'assessment_id' => $id->value, 'period_id' => $next->value,
            'warning' => false, 'prior_status' => 'first_evaluation', 'prior_reference' => 'FICTIONAL.PRIOR',
            'periods_reviewed' => true, 'occurred_on' => '2026-12-21'];
        $r = $service->review(null, 0, $sap->aid->student, $d, 'Fictional source-pinned outcome.');
        $case = new EntityId($r['proposal']['id']);
        $service->confirm(
            $case,
            0,
            $sap->aid->student,
            $d,
            'Fictional source-pinned outcome.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $f->grade('F', 1);
        self::assertFalse($service->show($case)['summary']['source_current']);
        self::assertSame('satisfactory', $service->show($case)['summary']['outcome']);
        try {
            $service->review($case, 1, $sap->aid->student, $d, 'Fictional obsolete assessment.');
            self::fail('An obsolete coursework source produced a fresh outcome.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame(1, $service->show($case)['version']);
        }
        $sap->save($id, 1, $sap->aid->student, $f->assessment());
        $r = $service->review($case, 1, $sap->aid->student, $d, 'Fictional corrected source outcome.');
        $service->confirm(
            $case,
            1,
            $sap->aid->student,
            $d,
            'Fictional corrected source outcome.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        self::assertSame('ineligible', $service->show($case)['summary']['outcome']);
    }
}
