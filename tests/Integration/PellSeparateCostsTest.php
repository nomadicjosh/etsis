<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Aid\ValueObject\EligibilityRules;
use Domain\Aid\ValueObject\PellCostProration;
use Domain\Aid\ValueObject\PellCosts;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\LessThanHalfCostFixture;

final class PellSeparateCostsTest extends TestCase
{
    private function fixture(): LessThanHalfCostFixture
    {
        require_once dirname(__DIR__) . '/Support/LessThanHalfCostFixture.php';
        return new LessThanHalfCostFixture();
    }

    private function input(LessThanHalfCostFixture $f, bool $less = false): array
    {
        $input = $f->input();
        $cost = &$input['pell_review']['cost_review'];
        if (!$less) {
            $cost['scope'] = 'ordinary_at_least_half_time';
            unset($cost['less_half']);
        }
        $cost['method'] = PellCostProration::SEPARATE;
        $cost['separate'] = ['licensing_basis' => null, 'qualified' => true];
        $cost['period_hours_milli'] = 18000;
        $cost['period_weeks'] = 20;
        $cost['costs']['tuition'] = 450000;
        $cost['costs']['housing'] = 500000;
        $cost['costs']['food'] = 100000;
        return $input;
    }

    private function refuses(callable $work, string $type = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $e) {
            self::assertInstanceOf($type, $e);
            return;
        }
        self::fail('An unqualified separate cost review succeeded.');
    }

    public function testSeparateHoursAndWeeksReproduceThePublishedGoldenExampleWithoutInventingAMultiplier(): void
    {
        $f = $this->fixture();
        $input = $this->input($f);
        $a = $f->release->f;
        $s = $a->sap->sap->aid->g->sis;
        $money = [$s->sql->rows('sis_pell_awards'), $s->sql->rows('sis_student_accounts'),
            $s->sql->rows('sis_journals')];
        $id = new EntityId($a->save(input: $input)['id']);
        $view = $a->service->show($id);
        $cost = $view['definition']['pell_review']['cost_review'];
        self::assertTrue($view['sources_current']);
        self::assertSame(1500000, $cost['result']['annual_display_minor']);
        self::assertSame('1500000', $cost['result']['annual_numerator']);
        self::assertSame('1', $cost['result']['annual_denominator']);
        self::assertSame('4', $cost['result']['groups']['hours']['multiplier_numerator']);
        self::assertSame('3', $cost['result']['groups']['hours']['multiplier_denominator']);
        self::assertSame('600000', $cost['result']['groups']['hours']['annual_numerator']);
        self::assertSame('900000', $cost['result']['groups']['weeks']['annual_numerator']);
        self::assertArrayNotHasKey('multiplier_numerator', $cost['result']);
        self::assertArrayNotHasKey('limiting_basis', $cost['result']);
        $total = $input['pell_review']['cost_review'];
        $total['method'] = PellCostProration::TOTAL;
        unset($total['separate']);
        self::assertSame(1400000, PellCosts::create($total, 2027)['result']['annual_display_minor']);
        self::assertNull($view['definition']['pell_review']['scheduled_review']);
        self::assertSame($money, [$s->sql->rows('sis_pell_awards'), $s->sql->rows('sis_student_accounts'),
            $s->sql->rows('sis_journals')]);
    }

    public function testExactGroupFractionsAreCombinedBeforeRoundingAndSupportEmptyGroupsAndQuarterCalendars(): void
    {
        $f = $this->fixture();
        $cost = $this->input($f)['pell_review']['cost_review'];
        $cost['costs'] = array_fill_keys(AttendanceCosts::COMPONENTS, 0);
        $cost['costs']['tuition'] = $cost['costs']['food'] = 100001;
        $r = PellCosts::create($cost, 2027)['result'];
        self::assertSame('1700017', $r['annual_numerator']);
        self::assertSame('6', $r['annual_denominator']);
        self::assertSame(283336, $r['annual_display_minor']);
        $cost['costs']['tuition'] = 0;
        self::assertSame(150002, PellCosts::create($cost, 2027)['result']['annual_display_minor']);
        $cost['calendar'] = 'quarter';
        $cost['year_hours_milli'] = 36000;
        $cost['period_hours_milli'] = 12001;
        $cost['period_weeks'] = 10;
        $cost['costs']['tuition'] = 12001;
        $r = PellCosts::create($cost, 2027)['result'];
        self::assertSame('36000', $r['groups']['hours']['annual_numerator']);
        self::assertSame(336003, $r['annual_display_minor']);
    }

    public function testLicensingNeedsAnActualQualifiedAssociationAndCannotBeSilentlyClassified(): void
    {
        $f = $this->fixture();
        $cost = $this->input($f)['pell_review']['cost_review'];
        $cost['costs']['licensing'] = 30000;
        $this->refuses(fn() => PellCosts::create($cost, 2027));
        $cost['separate']['licensing_basis'] = 'hours';
        $hours = PellCosts::create($cost, 2027)['result'];
        self::assertSame(1540000, $hours['annual_display_minor']);
        self::assertContains('licensing', $hours['groups']['hours']['components']);
        self::assertNotContains('licensing', $hours['groups']['weeks']['components']);
        $cost['separate']['licensing_basis'] = 'weeks';
        self::assertSame(1545000, PellCosts::create($cost, 2027)['result']['annual_display_minor']);
        $cost['separate']['qualified'] = false;
        $this->refuses(fn() => PellCosts::create($cost, 2027));
        $cost['separate']['qualified'] = true;
        $cost['costs']['licensing'] = 0;
        $this->refuses(fn() => PellCosts::create($cost, 2027));
    }

    public function testInvalidGroupsMethodsAndLimitsCannotAppendOrChangeTheRetainedCalculation(): void
    {
        $f = $this->fixture();
        $a = $f->release->f;
        $input = $this->input($f);
        $id = new EntityId($a->save(input: $input)['id']);
        $original = $a->service->show($id)['definition'];
        $s = $a->sap->sap->aid->g->sis;
        $events = $s->sql->rows('sis_history_events');
        foreach (['missing', 'unknown', 'unqualified', 'injected', 'over_limit'] as $kind) {
            $bad = $input;
            $cost = &$bad['pell_review']['cost_review'];
            match ($kind) {
                'missing' => $cost['method'] = null,
                'unknown' => $cost['method'] = 'unqualified_proration',
                'unqualified' => $cost['separate']['qualified'] = false,
                'injected' => $cost['separate']['hours'] = ['food'],
                'over_limit' => $cost['costs']['food'] = 99999999,
            };
            if ($kind === 'over_limit') {
                $cost['year_weeks'] = 104;
                $cost['period_weeks'] = 1;
            }
            unset($cost);
            $this->refuses(fn() => $a->save($id, 1, $bad));
            self::assertSame($events, $s->sql->rows('sis_history_events'));
        }
        foreach (['components', 'group_result', 'aggregate', 'method'] as $kind) {
            $bad = $original;
            $cost = &$bad['pell_review']['cost_review'];
            match ($kind) {
                'components' => $cost['result']['groups']['hours']['components'][] = 'food',
                'group_result' => $cost['result']['groups']['weeks']['annual_numerator'] = '1',
                'aggregate' => $cost['result']['annual_display_minor']++,
                'method' => $cost['method'] = PellCostProration::TOTAL,
            };
            unset($cost);
            $this->refuses(fn() => EligibilityRules::validate($bad));
        }
        self::assertSame($original, $a->service->show($id)['definition']);
        $this->refuses(fn() => PellCosts::create($input['pell_review']['cost_review'], 2026));
        $this->refuses(fn() => \Domain\Aid\ValueObject\PellAwardYearCatalog::requireAuthorization(2027));
    }

    public function testMethodCorrectionsAndOriginalReceiptsPreservePrivateHistoryAndDoNotAuthorizeMoney(): void
    {
        $f = $this->fixture();
        $a = $f->release->f;
        $student = $a->sap->sap->aid->student;
        $input = $this->input($f);
        $r = $a->service->review(null, 0, $student, $input, 'Fictional separate proration review.');
        $id = new EntityId($r['proposal']['id']);
        $confirm = fn() => $a->service->confirm(
            $id,
            0,
            $student,
            $input,
            'Fictional separate proration review.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $saved = $confirm();
        $original = $a->service->show($id)['definition'];
        $total = $input;
        $total['pell_review']['cost_review']['method'] = PellCostProration::TOTAL;
        unset($total['pell_review']['cost_review']['separate']);
        $a->save($id, 1, $total);
        $f->release->laterSource();
        $s = $a->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+2 days');
        $events = $s->sql->rows('sis_history_events');
        self::assertSame($saved, $confirm());
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertSame($original, $a->service->show($id, version: 1)['definition']);
        $a->sap->sap->aid->asOwner();
        $owner = $a->service->show($id, 'owner', 1);
        self::assertSame(['annual_display_minor' => 1500000, 'currency' => 'USD'], $owner['pell_cost']);
        foreach (['separate', 'licensing_basis', 'groups', 'PRIVATE', 'multiplier', 'components'] as $private) {
            self::assertStringNotContainsString($private, json_encode($owner, JSON_THROW_ON_ERROR));
        }
    }

    public function testLessThanHalfTimeRestrictionsRemainIndependentOfTheChosenProrationMethod(): void
    {
        $f = $this->fixture();
        $a = $f->release->f;
        $input = $this->input($f, true);
        $id = new EntityId($a->save(input: $input)['id']);
        $cost = $a->service->show($id)['definition']['pell_review']['cost_review'];
        self::assertSame(1500000, $cost['result']['annual_display_minor']);
        self::assertSame(3, $cost['result']['housing_food']['total_after_thirds']);
        $input['pell_review']['cost_review']['costs']['personal'] = 1;
        $this->refuses(fn() => $a->save($id, 1, $input));
        $input['pell_review']['cost_review']['costs']['personal'] = 0;
        $input['pell_review']['cost_review']['less_half'] = ['include_living' => false, 'history' => null];
        $input['pell_review']['cost_review']['costs']['housing'] = 0;
        $input['pell_review']['cost_review']['costs']['food'] = 0;
        $a->save($id, 1, $input);
        $cost = $a->service->show($id)['definition']['pell_review']['cost_review'];
        self::assertSame(600000, $cost['result']['annual_display_minor']);
        self::assertSame(0, $cost['result']['groups']['weeks']['source_total_minor']);
        self::assertNull($cost['less_half']['history']);
    }

    public function testReviewedMethodAndComponentAssociationsAreBoundToTheProofAndMandatoryAudit(): void
    {
        $f = $this->fixture();
        $a = $f->release->f;
        $input = $this->input($f);
        $input['pell_review']['cost_review']['costs']['licensing'] = 30000;
        $input['pell_review']['cost_review']['separate']['licensing_basis'] = 'hours';
        $student = $a->sap->sap->aid->student;
        $r = $a->service->review(null, 0, $student, $input, 'Fictional exact proration proof.');
        $id = new EntityId($r['proposal']['id']);
        $s = $a->sap->sap->aid->g->sis;
        $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_aid_eligibility',
            'sis_audit', 'sis_student_accounts', 'sis_journals', 'sis_pell_awards'];
        $snapshot = fn() => array_combine($tables, array_map($s->sql->rows(...), $tables));
        $before = $snapshot();
        foreach (['method', 'association'] as $change) {
            $bad = $input;
            if ($change === 'method') {
                $bad['pell_review']['cost_review']['method'] = PellCostProration::TOTAL;
                unset($bad['pell_review']['cost_review']['separate']);
            } else {
                $bad['pell_review']['cost_review']['separate']['licensing_basis'] = 'weeks';
            }
            $this->refuses(fn() => $a->service->confirm(
                $id,
                0,
                $student,
                $bad,
                'Fictional exact proration proof.',
                new EntityId($r['operation_id']),
                $r['review_token']
            ), \Domain\Shared\Exception\ValidationException::class);
            self::assertSame($before, $snapshot());
        }
        $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
        $audit->expects(self::atLeastOnce())->method('record')->willReturnCallback(static function (
            EntityId $actor,
            string $action
        ): void {
            if ($action === 'aid_eligibility.recorded') {
                throw new \RuntimeException('Fictional required proration audit failure.');
            }
        });
        $service = $a->make($audit);
        $this->refuses(fn() => $service->confirm(
            $id,
            0,
            $student,
            $input,
            'Fictional exact proration proof.',
            new EntityId($r['operation_id']),
            $r['review_token']
        ), \RuntimeException::class);
        self::assertSame($before, $snapshot());
    }

    public function testMalformedPrivateAssociationTraceDoesNotExposeTheCostInput(): void
    {
        $f = $this->fixture();
        $a = $f->release->f;
        $input = $this->input($f);
        $input['pell_review']['cost_review']['costs']['licensing'] = 30000;
        $input['pell_review']['cost_review']['separate']['licensing_basis'] = 'FICTIONAL.PRIVATE.ASSOCIATION';
        $before = ini_set('zend.exception_ignore_args', '0');
        try {
            $a->service->review(null, 0, $a->sap->sap->aid->student, $input, 'Fictional private association.');
            self::fail('An unqualified private association was accepted.');
        } catch (\InvalidArgumentException $e) {
            $trace = $e->__toString();
            self::assertStringNotContainsString('FICTIONAL.PRIVATE', $trace);
            self::assertStringContainsString('SensitiveParameterValue', $trace);
            foreach ($e->getTrace() as $frame) {
                if (!str_starts_with($frame['class'] ?? '', 'Domain\\Aid\\')) {
                    continue;
                }
                foreach ($frame['args'] ?? [] as $argument) {
                    self::assertFalse(is_array($argument), 'A private aid input array escaped parameter protection.');
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $before);
        }
    }
}
