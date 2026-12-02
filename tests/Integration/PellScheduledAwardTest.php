<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Aid\ValueObject\PellReview;
use Domain\Aid\ValueObject\PellScheduledAward;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\EligibilityFixture;

final class PellScheduledAwardTest extends TestCase
{
    private function flags(): array
    {
        return ['eligible' => 'Y', 'maximum' => '1', 'minimum' => '', 'iasg' => '', 'cfh' => '', 'version' => '1'];
    }

    private function fixture(bool $withFlags = true): EligibilityFixture
    {
        require_once dirname(__DIR__) . '/Support/EligibilityFixture.php';
        $f = new EligibilityFixture(pellFlags: $withFlags ? $this->flags() : null);
        $s = $f->sap->sap->aid->g->sis;
        foreach (['sis:aid:costs:read', 'sis:finance:read', 'sis:aid:costs:assign'] as $duty) {
            $permission = $s->sql->one('sis_access_permissions', ['name' => $duty]);
            $f->sap->sap->aid->g->roles->assign(
                GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($permission['id']),
                true
            );
        }
        return $f;
    }

    private function input(EligibilityFixture $f): array
    {
        $input = $f->input();
        $costs = array_fill_keys(AttendanceCosts::COMPONENTS, 0);
        $costs['tuition'] = 900000;
        $costs['housing'] = 100000;
        $costs['food'] = 50000;
        $input['pell_review'] = ['findings' => array_fill_keys(PellReview::CHECKS, [
            'status' => 'satisfied', 'reviewed_on' => '2026-12-21', 'reference' => 'FICTIONAL.PRIVATE.PELL',
        ]), 'leu_milli' => 599999, 'outcome' => 'clear', 'qualified' => true,
            'cost_review' => ['calendar' => 'semester', 'year_hours_milli' => 24000, 'period_hours_milli' => 18000,
                'year_weeks' => 30, 'period_weeks' => 20, 'costs' => $costs,
                'reference' => 'FICTIONAL.PRIVATE.ANNUAL', 'qualified' => true,
                'scope' => 'ordinary_at_least_half_time', 'method' => 'total_lesser_fraction'],
            'payment_review' => null, 'term_review' => null, 'scheduled_review' => ['qualified' => true]];
        return $input;
    }

    private function reject(callable $action, string $type = \InvalidArgumentException::class): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            self::assertInstanceOf($type, $e);
            return;
        }
        self::fail('An invalid Scheduled Award calculation succeeded.');
    }

    public function testPublishedAmountsRoutesAndThresholdBeforeFiveDollarRounding(): void
    {
        $rules = PellScheduledAward::catalog(2026);
        self::assertSame(739500, $rules['maximum_minor']);
        self::assertSame(74000, $rules['minimum_minor']);
        $cost = ['result' => ['annual_numerator' => '1400000', 'annual_denominator' => '1']];
        $source = ['sai' => -1500, 'pell' => $this->flags()];
        self::assertSame(739500, PellScheduledAward::calculate($rules, $source, $cost)['scheduled_display_minor']);
        $source['pell']['maximum'] = '';
        $source['sai'] = 1004;
        $result = PellScheduledAward::calculate($rules, $source, $cost);
        self::assertSame('calculated', $result['route']);
        self::assertSame(639000, $result['scheduled_display_minor']);
        $source['sai'] = 6655;
        self::assertSame(74000, PellScheduledAward::calculate($rules, $source, $cost)['scheduled_display_minor']);
        $source['sai'] = 6656;
        $this->reject(fn() => PellScheduledAward::calculate($rules, $source, $cost));
        $source['pell']['minimum'] = '3';
        self::assertSame('minimum', PellScheduledAward::calculate($rules, $source, $cost)['route']);
        $source['sai'] = 14790;
        $this->reject(fn() => PellScheduledAward::calculate($rules, $source, $cost));
        $source['pell']['iasg'] = '1';
        self::assertSame('special', PellScheduledAward::calculate($rules, $source, $cost)['route']);
        $source['pell']['version'] = '';
        $this->reject(fn() => PellScheduledAward::calculate($rules, $source, $cost));
        $source['pell']['version'] = '1';
        $source['pell']['eligible'] = '';
        $this->reject(fn() => PellScheduledAward::calculate($rules, $source, $cost));
        $this->reject(fn() => PellScheduledAward::catalog(2027));
    }

    public function testExactCoaCapDoesNotUseRoundedCostDisplayOrRoundTheCapToFiveDollars(): void
    {
        $cost = ['result' => ['annual_numerator' => '1000001', 'annual_denominator' => '3',
            'annual_display_minor' => 999999999]];
        $result = PellScheduledAward::calculate(
            PellScheduledAward::catalog(2026),
            ['sai' => -1500, 'pell' => $this->flags()],
            $cost
        );
        self::assertTrue($result['coa_limited']);
        self::assertSame('1000001', $result['scheduled_numerator']);
        self::assertSame('3', $result['scheduled_denominator']);
        self::assertSame(333334, $result['scheduled_display_minor']);
    }

    public function testQualifiedCalculationCorrectionsRemovalAndOwnerHistoryPreserveMoneyAndOriginalRows(): void
    {
        $f = $this->fixture();
        $s = $f->sap->sap->aid->g->sis;
        $money = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')];
        $input = $this->input($f);
        $id = new EntityId($f->save(input: $input)['id']);
        $original = $f->service->show($id)['definition'];
        $events = $s->sql->rows('sis_history_events');
        $input['pell_review']['cost_review']['costs']['tuition'] = 100000;
        $f->save($id, 1, $input);
        self::assertSame($original, $f->service->show($id, version: 1)['definition']);
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
        $input['pell_review']['scheduled_review'] = null;
        $this->reject(fn() => $f->save($id, 2, $input));
        $input['remove_scheduled'] = true;
        $f->save($id, 2, $input);
        self::assertNull($f->service->show($id)['definition']['pell_review']['scheduled_review']);
        $f->sap->sap->aid->asOwner();
        $owner = $f->service->show($id, 'owner', 1);
        self::assertSame(['scheduled_display_minor' => 739500, 'currency' => 'USD'], $owner['pell_scheduled']);
        $json = json_encode($owner, JSON_THROW_ON_ERROR);
        foreach (['sai', 'maximum_minor', 'minimum_minor', 'scheduled_numerator', 'PRIVATE', 'iasg'] as $private) {
            self::assertStringNotContainsString($private, $json);
        }
        self::assertSame($money, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')]);
    }

    public function testAbsentIndicatorsCostsClearanceAndQualificationCannotBeInvented(): void
    {
        $old = $this->fixture(false);
        $this->reject(fn() => $old->save(input: $this->input($old)));
        $f = $this->fixture();
        foreach (['costs', 'general', 'pell', 'qualified'] as $bad) {
            $input = $this->input($f);
            match ($bad) {
                'costs' => $input['pell_review']['cost_review'] = null,
                'general' => $input['outcome'] = 'follow_up',
                'pell' => $input['pell_review']['outcome'] = 'follow_up',
                'qualified' => $input['pell_review']['scheduled_review']['qualified'] = false,
            };
            $this->reject(fn() => $f->save(input: $input));
        }
    }

    public function testChangedSourceOriginalRetryAndCostReadRevocationPreserveTheOriginalBasis(): void
    {
        $f = $this->fixture();
        $input = $this->input($f);
        $student = $f->sap->sap->aid->student;
        $r = $f->service->review(null, 0, $student, $input, 'Fictional scheduled review.');
        $id = new EntityId($r['proposal']['id']);
        $confirm = fn() => $f->service->confirm(
            $id,
            0,
            $student,
            $input,
            'Fictional scheduled review.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $saved = $confirm();
        $f->save($id, 1, ['kind' => 'void', 'owner_message' => 'Mistaken calculation withdrawn.']);
        $s = $f->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+2 hours');
        self::assertSame($saved, $confirm());
        $f->isir->receive(\Tests\Support\IsirFixture::source(2));
        self::assertFalse($f->service->show($id)['sources_current']);
        $this->reject(fn() => $f->save($id, 2, $input));
        $permission = $s->sql->one('sis_access_permissions', ['name' => 'sis:aid:costs:read']);
        $f->sap->sap->aid->g->roles->assign(
            GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission['id']),
            false
        );
        $view = $f->service->show($id, version: 1);
        self::assertArrayNotHasKey('scheduled_review', $view['definition']['pell_review']);
        $context = $f->service->context($student, 2026, $f->sap->sap->pursuit, $f->sap->next, $f->source);
        self::assertArrayNotHasKey('scheduled_source', $context);
        $this->reject($confirm, AccessDeniedException::class);
    }

    public function testNewIndicatorsCannotReplaceUnknownFieldsOnTheSameRecordedTransaction(): void
    {
        $f = $this->fixture(false);
        $s = $f->sap->sap->aid->g->sis;
        $before = $s->sql->rows('sis_history_events');
        $received = \Tests\Support\IsirFixture::source();
        $received['pell'] = $this->flags();
        $this->reject(
            fn() => $f->isir->receive($received),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertArrayNotHasKey('pell', $f->isirLedger->load($f->source)['state']['transactions'][1]);
    }

    public function testSourceChangeAtFinalAuditRollsBackTheCalculationAndSourceObservation(): void
    {
        $f = $this->fixture();
        $s = $f->sap->sap->aid->g->sis;
        $f->service = $f->make(new class ($f) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private EligibilityFixture $fixture)
            {
            }

            public function forSubject(EntityId $subject): array
            {
                return [];
            }

            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'aid_eligibility.recorded') {
                    $this->fixture->isir->receive(\Tests\Support\IsirFixture::source(2));
                }
            }
        });
        $before = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $f->save(input: $this->input($f)));
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertSame([], $s->sql->rows('sis_aid_eligibility'));
    }
}
