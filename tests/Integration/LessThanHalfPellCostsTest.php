<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\LessThanHalfCostFixture;

final class LessThanHalfPellCostsTest extends TestCase
{
    private function fixture(): LessThanHalfCostFixture
    {
        require_once dirname(__DIR__) . '/Support/LessThanHalfCostFixture.php';
        return new LessThanHalfCostFixture();
    }

    private function refuses(callable $work, string $type = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $e) {
            self::assertInstanceOf($type, $e);
            return;
        }
        self::fail('An unqualified less-than-half-time cost decision succeeded.');
    }

    public function testExcludedLivingCostsAndMinimizedOwnerHistoryCreateNoMoney(): void
    {
        $f = $this->fixture();
        $a = $f->release->f;
        $s = $a->sap->sap->aid->g->sis;
        $money = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals'),
            $s->sql->rows('sis_pell_awards')];
        $id = new EntityId($a->save(input: $f->input(false))['id']);
        $r = $a->service->show($id);
        self::assertTrue($r['sources_current']);
        self::assertSame(1800000, $r['definition']['pell_review']['cost_review']['result']['annual_display_minor']);
        self::assertFalse($r['definition']['pell_review']['cost_review']['result']['housing_food']['included']);
        $a->sap->sap->aid->asOwner();
        $owner = $a->service->show($id, 'owner');
        self::assertSame(['annual_display_minor' => 1800000, 'currency' => 'USD'], $owner['pell_cost']);
        foreach (['PRIVATE', 'prior_total', 'institution', 'include_living', 'reference'] as $private) {
            self::assertStringNotContainsString($private, json_encode($owner, JSON_THROW_ON_ERROR));
        }
        self::assertSame($money, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals'),
            $s->sql->rows('sis_pell_awards')]);
    }

    public function testSemesterAndQuarterInclusionsRespectBothExactLimits(): void
    {
        $f = $this->fixture();
        $a = $f->release->f;
        $id = new EntityId($a->save(input: $f->input(total: 6, consecutive: 3))['id']);
        $c = $a->service->show($id)['definition']['pell_review']['cost_review'];
        self::assertSame(9, $c['result']['housing_food']['total_after_thirds']);
        self::assertSame(6, $c['result']['housing_food']['consecutive_after_thirds']);
        self::assertSame([], $c['less_half']['history']['institution']);
        self::assertSame(2100000, $c['result']['annual_display_minor']);
        $quarter = $f->input(total: 7, consecutive: 4);
        $quarter['pell_review']['cost_review']['calendar'] = 'quarter';
        $quarter['pell_review']['cost_review']['year_hours_milli'] = 36000;
        $quarter['pell_review']['cost_review']['period_weeks'] = 10;
        $a->save($id, 1, $quarter);
        $c = $a->service->show($id)['definition']['pell_review']['cost_review'];
        self::assertSame(2, $c['result']['housing_food']['term_thirds']);
        self::assertSame(9, $c['result']['housing_food']['total_after_thirds']);
        self::assertSame(6, $c['result']['housing_food']['consecutive_after_thirds']);
    }

    public function testUnknownUnqualifiedOverLimitExcludedPersonalAndForgedHistoryCannotBeRecorded(): void
    {
        $f = $this->fixture();
        $a = $f->release->f;
        foreach (['total', 'consecutive', 'unknown', 'future', 'personal', 'food', 'qualified', 'forged'] as $change) {
            $input = $f->input();
            $c = &$input['pell_review']['cost_review'];
            match ($change) {
                'total' => $c['less_half']['history']['prior_total_thirds'] = 7,
                'consecutive' => $c['less_half']['history'] = array_replace($c['less_half']['history'], [
                    'prior_total_thirds' => 6, 'prior_consecutive_thirds' => 6,
                ]),
                'unknown' => $c['less_half']['history']['prior_total_thirds'] = null,
                'future' => $c['less_half']['history']['observed_on'] = '2027-08-02',
                'personal' => $c['costs']['personal'] = 1,
                'food' => $c['costs']['food'] = 0,
                'qualified' => $c['less_half']['history']['qualified'] = false,
                'forged' => $c['less_half']['history']['institution'] = [],
            };
            unset($c);
            $before = $a->sap->sap->aid->g->sis->sql->rows('sis_history_events');
            $this->refuses(fn() => $a->save(input: $input));
            self::assertSame($before, $a->sap->sap->aid->g->sis->sql->rows('sis_history_events'));
        }
        $input = $f->input(false);
        $input['pell_review']['cost_review']['costs']['food'] = 1;
        $this->refuses(fn() => $a->save(input: $input));
    }

    public function testActualLocalClaimsBoundPriorCountsAndStableRequalificationDoesNotCreateCircularStaleness(): void
    {
        $f = $this->fixture();
        $a = $f->release->f;
        $fall = new EntityId($a->save(input: $f->input())['id']);
        $springTerm = $f->term('FICT.SPRING.2728', '2028-01-05', '2028-05-20');
        $this->refuses(fn() => $a->save(input: $f->forTerm($springTerm)));
        $spring = new EntityId($a->save(input: $f->forTerm($springTerm, 3, 3))['id']);
        self::assertFalse($a->service->show($fall)['sources_current']);
        $old = $a->service->show($fall, version: 1)['definition'];
        $a->save($fall, 1, $f->input());
        self::assertTrue($a->service->show($fall)['sources_current']);
        self::assertTrue($a->service->show($spring)['sources_current']);
        self::assertSame($old, $a->service->show($fall, version: 1)['definition']);
        $c = $a->service->show($spring)['definition']['pell_review']['cost_review'];
        self::assertSame(3, $c['result']['housing_food']['known_prior_thirds']);
        self::assertSame($fall->value, $c['less_half']['history']['institution'][0]['id']);
        self::assertSame(1, $c['less_half']['history']['institution'][0]['version']);
    }

    public function testACompetingRealClaimStopsAnEarlierProofAndOverlappingTermsCannotDoubleClaim(): void
    {
        $f = $this->fixture();
        $a = $f->release->f;
        $student = $a->sap->sap->aid->student;
        $spring = $f->term('FICT.SPRING.2728', '2028-01-05', '2028-05-20');
        $input = $f->forTerm($spring);
        $r = $a->service->review(null, 0, $student, $input, 'Fictional reviewed complete allowance history.');
        $a->save(input: $f->input());
        $before = $a->sap->sap->aid->g->sis->sql->rows('sis_history_events');
        $this->refuses(fn() => $a->service->confirm(
            new EntityId($r['proposal']['id']),
            0,
            $student,
            $input,
            'Fictional reviewed complete allowance history.',
            new EntityId($r['operation_id']),
            $r['review_token']
        ));
        self::assertSame($before, $a->sap->sap->aid->g->sis->sql->rows('sis_history_events'));
        $overlap = $f->term('FICT.OVERLAP.2728', '2027-09-01', '2027-12-15');
        $this->refuses(fn() => $a->save(input: $f->forTerm($overlap)));
    }

    public function testMandatoryAuditCompetingClaimRollsBackBothDecisionsAndTheirReceipts(): void
    {
        $f = $this->fixture();
        $a = $f->release->f;
        $s = $a->sap->sap->aid->g->sis;
        $spring = $f->term('FICT.SPRING.2728', '2028-01-05', '2028-05-20');
        $input = $f->input();
        $student = $a->sap->sap->aid->student;
        $r = $a->service->review(null, 0, $student, $input, 'Fictional actual allowance review.');
        $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
        $audit->expects(self::atLeastOnce())->method('record')->willReturnCallback(function (
            EntityId $actor,
            string $action
        ) use (
            $a,
            $f,
            $spring
): void {
            if ($action === 'aid_eligibility.recorded') {
                $a->save(input: $f->forTerm($spring, 3, 3));
            }
        });
        $service = $a->make($audit);
        $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations',
            'sis_aid_eligibility', 'sis_audit', 'sis_student_accounts', 'sis_journals', 'sis_pell_awards'];
        $snapshot = fn() => array_combine($tables, array_map($s->sql->rows(...), $tables));
        $before = $snapshot();
        $this->refuses(
            fn() => $service->confirm(
                new EntityId($r['proposal']['id']),
                0,
                $student,
                $input,
                'Fictional actual allowance review.',
                new EntityId($r['operation_id']),
                $r['review_token']
            ),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        self::assertSame($before, $snapshot());
    }

    public function testChangedExternalObservationInvalidatesPeerCountersWhileAcceptedHistoryKeepsItsReceipt(): void
    {
        $f = $this->fixture();
        $a = $f->release->f;
        $input = $f->input();
        $student = $a->sap->sap->aid->student;
        $r = $a->service->review(null, 0, $student, $input, 'Fictional actual allowance review.');
        $confirm = fn() => $a->service->confirm(
            new EntityId($r['proposal']['id']),
            0,
            $student,
            $input,
            'Fictional actual allowance review.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $saved = $confirm();
        $fall = new EntityId($saved['id']);
        $springTerm = $f->term('FICT.SPRING.2728', '2028-01-05', '2028-05-20');
        $springInput = $f->forTerm($springTerm, 3, 3);
        $spring = new EntityId($a->save(input: $springInput)['id']);
        $a->save($fall, 1, $input);
        self::assertTrue($a->service->show($fall)['sources_current']);
        $springInput['pell_review']['cost_review']['less_half']['history']['reference'] =
        'FICTIONAL.PRIVATE.REVISED.EXTERNAL.OBSERVATION';
        $a->save($spring, 1, $springInput);
        self::assertFalse($a->service->show($fall)['sources_current']);
        $s = $a->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+2 days');
        $events = $s->sql->rows('sis_history_events');
        self::assertSame($saved, $confirm());
        self::assertSame($events, $s->sql->rows('sis_history_events'));
    }

    public function testMalformedPrivateAllowanceDiagnosticsRemainProtectedThroughTheRealReviewService(): void
    {
        $f = $this->fixture();
        $a = $f->release->f;
        $input = $f->input();
        $input['pell_review']['cost_review']['less_half']['history']['reference'] = "FICTIONAL.PRIVATE.HISTORY\0";
        $before = ini_set('zend.exception_ignore_args', '0');
        try {
            $a->service->review(null, 0, $a->sap->sap->aid->student, $input, 'Fictional reviewed allowance.');
            self::fail('Malformed private allowance history was accepted.');
        } catch (\InvalidArgumentException $e) {
            $trace = $e->__toString();
            $protected = 0;
            foreach ($e->getTrace() as $frame) {
                if (!str_starts_with($frame['class'] ?? '', 'Domain\\Aid\\')) {
                    continue;
                }
                foreach ($frame['args'] ?? [] as $argument) {
                    self::assertFalse(is_array($argument), 'An aid input array was exposed in the exception trace.');
                    if (is_string($argument)) {
                        self::assertStringNotContainsString('FICTIONAL.PRIVATE.HISTORY', $argument);
                    }
                    if ($argument instanceof \SensitiveParameterValue) {
                        ++$protected;
                    }
                }
            }
            self::assertGreaterThan(0, $protected);
            self::assertStringNotContainsString('FICTIONAL.PRIVATE.HISTORY', $trace);
            self::assertStringContainsString('SensitiveParameterValue', $trace);
        } finally {
            ini_set('zend.exception_ignore_args', $before === false ? '1' : $before);
        }
    }

    public function testAnAuthenticAcceptedReceiptSurvivesPeerProjectionDamageWhilePrivateSourceReadsFailClosed(): void
    {
        $f = $this->fixture();
        $a = $f->release->f;
        $fall = new EntityId($a->save(input: $f->input())['id']);
        $spring = $f->term('FICT.SPRING.2728', '2028-01-05', '2028-05-20');
        $input = $f->forTerm($spring, 3, 3);
        $student = $a->sap->sap->aid->student;
        $r = $a->service->review(null, 0, $student, $input, 'Fictional actual source-bound cost review.');
        $confirm = fn() => $a->service->confirm(
            new EntityId($r['proposal']['id']),
            0,
            $student,
            $input,
            'Fictional actual source-bound cost review.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $saved = $confirm();
        $s = $a->sap->sap->aid->g->sis;
        $events = $s->sql->rows('sis_history_events');
        $s->sql->update('sis_aid_eligibility', ['status' => 'follow_up'], ['id' => $fall->value]);
        self::assertSame($saved, $confirm());
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $a->service->show(new EntityId($saved['id']));
    }
}
