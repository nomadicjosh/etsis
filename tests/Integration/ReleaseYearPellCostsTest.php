<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Aid\ValueObject\EligibilityRules;
use Domain\Aid\ValueObject\PellCosts;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\ReleaseYearEligibilityFixture;

final class ReleaseYearPellCostsTest extends TestCase
{
    private function fixture(): ReleaseYearEligibilityFixture
    {
        require_once dirname(__DIR__) . '/Support/ReleaseYearEligibilityFixture.php';
        $f = new ReleaseYearEligibilityFixture();
        foreach (['sis:aid:costs:read', 'sis:finance:read', 'sis:aid:costs:assign'] as $duty) {
            $this->grant($f, $duty, true);
        }
        return $f;
    }

    private function grant(ReleaseYearEligibilityFixture $f, string $duty, bool $enabled): void
    {
        $s = $f->f->sap->sap->aid->g->sis;
        $p = $s->sql->one('sis_access_permissions', ['name' => $duty]);
        $f->f->sap->sap->aid->g->roles->assign(
            GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($p['id']),
            $enabled
        );
    }

    private function input(ReleaseYearEligibilityFixture $f): array
    {
        $input = $f->input();
        $costs = array_fill_keys(AttendanceCosts::COMPONENTS, 0);
        $costs['tuition'] = 900000;
        $costs['housing'] = 100000;
        $costs['food'] = 50000;
        $input['pell_review']['cost_review'] = [
            'calendar' => 'semester', 'year_hours_milli' => 24000, 'period_hours_milli' => 12000,
            'year_weeks' => 30, 'period_weeks' => 15, 'costs' => $costs,
            'reference' => 'FICTIONAL.PRIVATE.2728.COST', 'qualified' => true,
            'scope' => 'ordinary_at_least_half_time', 'method' => 'total_lesser_fraction',
        ];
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
        self::fail('An unqualified release-year cost action succeeded.');
    }

    private function money(ReleaseYearEligibilityFixture $f): array
    {
        $s = $f->f->sap->sap->aid->g->sis;
        return [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals'),
            $s->sql->rows('sis_pell_awards')];
    }

    public function testReleaseYearCostsRetainGenuinePublishedSourcesAndExactFractionalResults(): void
    {
        $f = $this->fixture();
        $c = $this->input($f)['pell_review']['cost_review'];
        $c['period_hours_milli'] = 18000;
        $c['period_weeks'] = 20;
        $r = PellCosts::create($c, 2027);
        self::assertSame(1400000, $r['result']['annual_display_minor']);
        self::assertSame('4', $r['result']['multiplier_numerator']);
        self::assertSame('3', $r['result']['multiplier_denominator']);
        self::assertSame('2026-12-02', $r['rules_reviewed_on']);
        self::assertNotSame(PellCosts::catalog(2026)['edition'], $r['edition']);
        self::assertContains('https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/' .
            'ch3-pell-grant-enrollment-intensity-and-cost-attendance', $r['references']);
        self::assertContains('https://www.ecfr.gov/current/title-34/section-668.3', $r['references']);
        $c['year_hours_milli'] = 36000;
        self::assertSame('weeks', PellCosts::create($c, 2027)['result']['limiting_basis']);
        $c['period_hours_milli'] = 24000;
        self::assertSame('both', PellCosts::create($c, 2027)['result']['limiting_basis']);
        $c['calendar'] = 'quarter';
        $c['period_hours_milli'] = 48000;
        $c['period_weeks'] = 10;
        self::assertSame(787500, PellCosts::create($c, 2027)['result']['annual_display_minor']);
        $c['calendar'] = 'semester';
        $c['year_hours_milli'] = 24000;
        $c['period_hours_milli'] = 18000;
        $c['period_weeks'] = 20;
        $c['costs'] = array_fill_keys(AttendanceCosts::COMPONENTS, 0);
        $c['costs']['food'] = 100001;
        $r = PellCosts::create($c, 2027);
        self::assertSame('400004', $r['result']['annual_numerator']);
        self::assertSame('3', $r['result']['annual_denominator']);
        self::assertSame(133335, $r['result']['annual_display_minor']);
        $this->refuses(fn() => PellCosts::create($c, 2028));
    }

    public function testRecordedCostCorrectionsExplicitRemovalAndOwnerHistoryNeverCreateMoney(): void
    {
        $f = $this->fixture();
        $a = $f->f;
        $money = $this->money($f);
        $input = $this->input($f);
        $id = new EntityId($a->save(input: $input)['id']);
        $original = $a->service->show($id)['definition'];
        self::assertTrue($a->service->show($id)['sources_current']);
        self::assertSame(2100000, $original['pell_review']['cost_review']['result']['annual_display_minor']);
        $input['pell_review']['cost_review']['costs']['tuition'] = 800000;
        $a->save($id, 1, $input);
        self::assertSame($original, $a->service->show($id, version: 1)['definition']);
        $input['pell_review']['cost_review'] = null;
        $this->refuses(fn() => $a->save($id, 2, $input));
        $input['remove_pell_costs'] = true;
        $a->save($id, 2, $input);
        self::assertNull($a->service->show($id)['definition']['pell_review']['cost_review']);
        $a->sap->sap->aid->asOwner();
        $owner = $a->service->show($id, 'owner', 1);
        self::assertSame(['annual_display_minor' => 2100000, 'currency' => 'USD'], $owner['pell_cost']);
        foreach (
            ['PRIVATE', 'costs', 'reference', 'year_hours', 'qualified', 'annual_numerator',
            'rules_reviewed_on'] as $private
        ) {
            self::assertStringNotContainsString($private, json_encode($owner, JSON_THROW_ON_ERROR));
        }
        self::assertSame($money, $this->money($f));
    }

    public function testWrongYearPublicationsReferencesDatesResultsAndUnsupportedScopesCannotBeRetained(): void
    {
        $f = $this->fixture();
        $id = new EntityId($f->f->save(input: $this->input($f))['id']);
        $d = $f->f->service->show($id)['definition'];
        foreach (['edition', 'references', 'date', 'result', 'scope'] as $change) {
            $bad = $d;
            $c = &$bad['pell_review']['cost_review'];
            match ($change) {
                'edition' => $c['edition'] = PellCosts::catalog(2026)['edition'],
                'references' => $c['references'] = ['https://unqualified.example.invalid/'],
                'date' => $c['rules_reviewed_on'] = '2027-08-02',
                'result' => $c['result']['annual_display_minor']++,
                'scope' => $c['scope'] = 'eligible_workforce_program',
            };
            unset($c);
            $this->refuses(fn() => EligibilityRules::validate($bad));
        }
        foreach (['less_than_half_time', 'prison_education', 'military_housing', 'correspondence'] as $scope) {
            $bad = $this->input($f);
            $bad['pell_review']['cost_review']['scope'] = $scope;
            $this->refuses(fn() => $f->f->save($id, 1, $bad));
        }
        $this->refuses(fn() => \Domain\Aid\ValueObject\PellScheduledAward::catalog(2027));
        $this->refuses(fn() => \Domain\Aid\ValueObject\PellAwardYearCatalog::requireAuthorization(2027));
        self::assertSame(1, $f->f->service->show($id)['version']);
    }

    public function testIndependentCostDutiesProtectWritesRemovalReadsAndExactAcceptedReceipts(): void
    {
        foreach (['sis:aid:costs:read', 'sis:finance:read', 'sis:aid:costs:assign'] as $duty) {
            $f = $this->fixture();
            $a = $f->f;
            $input = $this->input($f);
            $student = $a->sap->sap->aid->student;
            $r = $a->service->review(null, 0, $student, $input, 'Fictional release-year cost review.');
            $id = new EntityId($r['proposal']['id']);
            $confirm = fn() => $a->service->confirm(
                $id,
                0,
                $student,
                $input,
                'Fictional release-year cost review.',
                new EntityId($r['operation_id']),
                $r['review_token']
            );
            $saved = $confirm();
            $this->grant($f, $duty, false);
            $this->refuses($confirm, AccessDeniedException::class);
            $this->refuses(fn() => $a->save($id, 1, $input), AccessDeniedException::class);
            $remove = $f->input();
            $remove['remove_pell_costs'] = true;
            $this->refuses(fn() => $a->save($id, 1, $remove), AccessDeniedException::class);
            if ($duty !== 'sis:aid:costs:assign') {
                $read = $a->service->show($id);
                self::assertTrue($read['cost_restricted']);
                self::assertArrayNotHasKey('cost_review', $read['definition']['pell_review']);
                self::assertStringNotContainsString('2728.COST', json_encode($read, JSON_THROW_ON_ERROR));
            }
            $this->grant($f, $duty, true);
            $f->laterSource();
            $a->sap->sap->aid->g->sis->clock->time = $a->sap->sap->aid->g->sis->clock->time->modify('+2 days');
            self::assertSame($saved, $confirm());
            self::assertFalse($a->service->show($id)['sources_current']);
        }
    }

    public function testFinalAuditSourceTermAndAuthorityChangesRollBackTheCostFactAndItsReceipt(): void
    {
        foreach (['audit', 'source', 'period', 'authority'] as $change) {
            $f = $this->fixture();
            $a = $f->f;
            $s = $a->sap->sap->aid->g->sis;
            $input = $this->input($f);
            $student = $a->sap->sap->aid->student;
            $r = $a->service->review(null, 0, $student, $input, 'Fictional reviewed annual costs.');
            $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
            $audit->expects(self::atLeastOnce())->method('record')->willReturnCallback(function (
                EntityId $actor,
                string $action
            ) use (
                $change,
                $f,
                $a,
                $s
): void {
                if ($action !== 'aid_eligibility.recorded') {
                    return;
                }
                match ($change) {
                    'audit' => throw new \RuntimeException('Fictional mandatory annual-cost audit failure.'),
                    'source' => $f->laterSource(),
                    'period' => $s->sql->update('sis_terms', ['ends_on' => '2027-12-19'], [
                        'id' => $a->sap->next->value,
                    ]),
                    'authority' => $this->grant($f, 'sis:aid:costs:assign', false),
                };
            });
            $service = $a->make($audit);
            $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations',
                'sis_aid_eligibility', 'sis_isir_applications', 'sis_audit', 'sis_terms',
                'sis_access_user_permissions', 'sis_student_accounts', 'sis_journals', 'sis_pell_awards'];
            $snapshot = fn() => array_combine($tables, array_map($s->sql->rows(...), $tables));
            $before = $snapshot();
            $this->refuses(
                fn() => $service->confirm(
                    new EntityId($r['proposal']['id']),
                    0,
                    $student,
                    $input,
                    'Fictional reviewed annual costs.',
                    new EntityId($r['operation_id']),
                    $r['review_token']
                ),
                match ($change) {
                    'audit' => \RuntimeException::class,
                    'authority' => AccessDeniedException::class,
                    default => \Domain\Shared\Exception\ConcurrentModificationException::class,
                }
            );
            self::assertSame($before, $snapshot());
        }
    }

    public function testInvalidPrivateCostArgumentsStayProtectedEvenWhenExceptionArgumentCaptureIsEnabled(): void
    {
        $f = $this->fixture();
        $input = $this->input($f)['pell_review']['cost_review'];
        $input['reference'] = 'FICTIONAL.PRIVATE.COST.DIAGNOSTIC';
        $before = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            foreach (['reference', 'shape', 'component', 'credits'] as $kind) {
                $bad = $input;
                match ($kind) {
                    'reference' => $bad['reference'] .= "\0",
                    'shape' => $bad['PRIVATE.UNEXPECTED.COST.FIELD'] = 'FICTIONAL.PRIVATE.COST.DIAGNOSTIC',
                    'component' => $bad['costs']['dependent_care'] = 'FICTIONAL.PRIVATE.COST.DIAGNOSTIC',
                    'credits' => null,
                };
                try {
                    if ($kind === 'credits') {
                        PellCosts::credits('FICTIONAL.PRIVATE.COST.DIAGNOSTIC');
                    } else {
                        PellCosts::create($bad, 2027);
                    }
                    self::fail('Invalid diagnostic cost data was accepted.');
                } catch (\InvalidArgumentException $e) {
                    $diagnostic = $e->__toString() . var_export($e->getTrace(), true);
                    self::assertStringNotContainsString('FICTIONAL.PRIVATE.COST.DIAGNOSTIC', $diagnostic);
                    self::assertStringNotContainsString('PRIVATE.UNEXPECTED.COST.FIELD', $diagnostic);
                    self::assertStringContainsString('SensitiveParameterValue', $diagnostic);
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $before);
        }
    }
}
