<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\PellPriorTerms;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsirFixture;
use Tests\Support\PellReconciliationFixture;

final class PellNoAwardTest extends TestCase
{
    private function fixture(bool $withCurrent = false): PellReconciliationFixture
    {
        require_once dirname(__DIR__) . '/Support/PellReconciliationFixture.php';
        $g = new PellReconciliationFixture();
        if ($withCurrent) {
            $g->f->save(input: $g->current());
        }
        return $g;
    }

    public function update(PellReconciliationFixture $g, int $sai = 14790, int $number = 2, ?array $flags = null): void
    {
        $source = IsirFixture::source($number);
        $source['sai'] = $sai;
        $source['pell'] = $flags ?? ['eligible' => '', 'maximum' => '', 'minimum' => '',
            'iasg' => '', 'cfh' => '', 'version' => '1'];
        $g->f->isir->receive($source);
        $g->f->decide('reviewed', 'reviewed');
    }

    private function input(PellReconciliationFixture $g): array
    {
        return ['kind' => 'recalculate_pell', 'source_id' => $g->f->source->value, 'qualified' => true];
    }

    private function year(PellReconciliationFixture $g): array
    {
        $student = $g->f->sap->sap->aid->student;
        $list = $g->f->service->yearWorklist($student, 2026);
        $input = ['year' => 2026, 'source_id' => $g->f->source->value, 'anchor_id' => $list['anchor_id'],
            'inventory_hash' => $list['inventory_hash'], 'reference' => 'FICTIONAL.PRIVATE.NO.AWARD.YEAR',
            'complete_qualified' => true, 'qualified' => true];
        $r = $g->f->service->reviewYear($student, $input, 'Fictional qualified no-award recalculation.');
        return [$input, $r];
    }

    private function confirmYear(PellReconciliationFixture $g, array $input, array $r): array
    {
        return $g->f->service->confirmYear(
            $g->f->sap->sap->aid->student,
            $input,
            'Fictional qualified no-award recalculation.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }

    private function reject(callable $action, string $type = \InvalidArgumentException::class): void
    {
        try {
            $action();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An unsupported no-award review succeeded.');
    }

    public function testFinancialNoAwardPreservesOriginalEligibilityAndExactHistoryWithoutCreatingADebt(): void
    {
        $g = $this->fixture();
        $f = $g->f;
        $s = $f->sap->sap->aid->g->sis;
        $original = $f->service->show($g->prior)['definition'];
        $this->update($g);
        $events = $s->sql->rows('sis_history_events');
        $money = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')];
        $f->save($g->prior, 1, $this->input($g));
        $view = $f->service->show($g->prior);
        $d = $view['definition'];
        foreach (['sources', 'reviewed_on', 'findings', 'outcome', 'owner_message'] as $key) {
            self::assertSame($original[$key], $d[$key]);
        }
        $annual = $d['pell_review']['recalculation']['annual_outcome']['result'];
        self::assertSame('no_award', $annual['status']);
        self::assertSame('sai_ceiling', $annual['reason']);
        self::assertSame('no_award', $view['summary']['pell_calculation_outcome']);
        self::assertSame(0, $d['pell_review']['scheduled_review']['result']['scheduled_display_minor']);
        self::assertSame('0', $d['pell_review']['term_review']['result']['term_numerator']);
        self::assertSame(0, $d['pell_review']['term_review']['result']['term_display_minor']);
        self::assertFalse($view['sources_current']);
        self::assertSame($original, $f->service->show($g->prior, version: 1)['definition']);
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
        self::assertSame($money, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')]);
    }

    public function testCoordinatedZeroResultsRemainIncludedAndCanBeGenuinelyRecalculatedBackToAnAward(): void
    {
        $g = $this->fixture(withCurrent: true);
        $this->update($g, 6656);
        [$input, $r] = $this->year($g);
        $saved = $this->confirmYear($g, $input, $r);
        self::assertCount(2, $saved['items']);
        $student = $g->f->sap->sap->aid->student;
        $list = $g->f->service->yearWorklist($student, 2026);
        self::assertTrue($list['coordinated_current']);
        self::assertSame(['included', 'included'], array_column($list['items'], 'status'));
        foreach ($saved['items'] as $item) {
            $view = $g->f->service->show(new EntityId($item['id']));
            $scheduled = $view['definition']['pell_review']['scheduled_review']['result'];
            self::assertSame(0, $scheduled['scheduled_display_minor']);
            self::assertSame(
                'below_minimum',
                $view['definition']['pell_review']['recalculation']['annual_outcome']['result']['reason']
            );
        }
        $this->update($g, 1000, 3, ['eligible' => 'Y', 'maximum' => '', 'minimum' => '',
            'iasg' => '', 'cfh' => '', 'version' => '1']);
        self::assertFalse($g->f->service->yearWorklist($student, 2026)['coordinated_current']);
        [$input, $r] = $this->year($g);
        foreach ($this->confirmYear($g, $input, $r)['items'] as $item) {
            $id = new EntityId($item['id']);
            $view = $g->f->service->show($id);
            self::assertSame('award', $view['summary']['pell_calculation_outcome']);
            $scheduled = $view['definition']['pell_review']['scheduled_review']['result'];
            self::assertSame(639500, $scheduled['scheduled_display_minor']);
            self::assertSame('no_award', $g->f->service->show($id, version: 2)['summary']['pell_calculation_outcome']);
        }
    }

    public function testUnknownProcessingAndUnexplainedBlankEligibilityCannotBecomeAnAcceptedZero(): void
    {
        foreach (['unexplained', 'unknown_version'] as $bad) {
            $g = $this->fixture(withCurrent: true);
            $flags = ['eligible' => '', 'maximum' => '', 'minimum' => '',
                'iasg' => '', 'cfh' => '', 'version' => $bad === 'unknown_version' ? '' : '1'];
            $this->update($g, $bad === 'unexplained' ? 1000 : 14790, flags: $flags);
            $s = $g->f->sap->sap->aid->g->sis;
            $events = $s->sql->rows('sis_history_events');
            $this->reject(fn() => $g->f->save($g->prior, 1, $this->input($g)));
            $this->reject(fn() => $this->year($g));
            self::assertSame($events, $s->sql->rows('sis_history_events'));
        }
    }

    public function testOwnersReceiveOnlyTheCuratedNoAwardOutcomeAndTheirOriginalHistoricalAmounts(): void
    {
        $g = $this->fixture();
        $this->update($g);
        $g->f->save($g->prior, 1, $this->input($g));
        $g->f->sap->sap->aid->asOwner();
        $owner = $g->f->service->show($g->prior, 'owner');
        self::assertSame('no_award', $owner['summary']['pell_calculation_outcome']);
        self::assertSame(['scheduled_display_minor' => 0, 'currency' => 'USD'], $owner['pell_scheduled']);
        $original = $g->f->service->show($g->prior, 'owner', version: 1);
        self::assertSame(739500, $original['pell_scheduled']['scheduled_display_minor']);
        $privateFields = ['annual_outcome', 'sai_ceiling', 'PRIVATE',
            'calculation_source', 'source_hash', 'year_review'];
        foreach ($privateFields as $private) {
            self::assertStringNotContainsString($private, json_encode($owner, JSON_THROW_ON_ERROR));
        }
        $this->reject(fn() => $g->f->save($g->prior, 2, $this->input($g)), AccessDeniedException::class);
    }

    public function testLaterISIRChangeRollsBackEveryCoordinatedZeroAndItsConcurrentSourceChange(): void
    {
        $g = $this->fixture(withCurrent: true);
        $this->update($g);
        [$input, $r] = $this->year($g);
        $g->f->service = $g->f->make(new class ($g, $this) implements AuditTrail {
            public function __construct(private PellReconciliationFixture $g, private PellNoAwardTest $test)
            {
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'aid_eligibility.year_recalculated') {
                    $this->test->update($this->g, 1000, 3, ['eligible' => 'Y', 'maximum' => '', 'minimum' => '',
                        'iasg' => '', 'cfh' => '', 'version' => '1']);
                }
            }
        });
        $s = $g->f->sap->sap->aid->g->sis;
        $events = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $this->confirmYear($g, $input, $r), ConcurrentModificationException::class);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
    }

    public function testOriginalAcceptedZeroRetrySurvivesVoidNewSourceAndExpiry(): void
    {
        $g = $this->fixture(withCurrent: true);
        $this->update($g);
        [$input, $r] = $this->year($g);
        $saved = $this->confirmYear($g, $input, $r);
        $g->f->save($g->prior, 2, ['kind' => 'void', 'owner_message' => 'Fictional mistaken case withdrawn.']);
        $this->update($g, 1000, 3, ['eligible' => 'Y', 'maximum' => '', 'minimum' => '',
            'iasg' => '', 'cfh' => '', 'version' => '1']);
        $s = $g->f->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+2 days');
        $events = $s->sql->rows('sis_history_events');
        self::assertSame($saved, $this->confirmYear($g, $input, $r));
        self::assertSame($events, $s->sql->rows('sis_history_events'));
    }

    public function testZeroSourcesCannotEnterThePositivePriorPaymentReconciliation(): void
    {
        $g = $this->fixture();
        $this->update($g);
        $g->f->save($g->prior, 1, $this->input($g));
        $record = $g->f->ledger->load($g->prior);
        $this->reject(fn() => PellPriorTerms::snapshot(
            ['id' => $record['id']] + $record['history'][1],
            0,
            'FICTIONAL.PRIVATE.ZERO.PAYMENT'
        ));
        $this->reject(fn() => $g->f->save(input: $g->current(0)));
    }

    public function testNoAwardClearsTheCeilingButPreservesObservedPaidAmountsWithoutInventingAnOverpayment(): void
    {
        $g = $this->fixture();
        $input = $g->current();
        $input['pell_review']['payment_review']['current_paid_minor'] = 10000;
        $input['pell_review']['payment_review']['annual_used_units'] = 600000000;
        $id = new EntityId($g->f->save(input: $input)['id']);
        $this->update($g);
        $g->f->save($id, 1, $this->input($g));
        $d = $g->f->service->show($id)['definition'];
        self::assertNull($d['pell_review']['payment_review']);
        self::assertSame(
            10000,
            $g->f->service->show($id, version: 1)['definition']['pell_review']['payment_review']['current_paid_minor']
        );
        self::assertArrayNotHasKey('overpayment_minor', $d['pell_review']['recalculation']);
        $this->reject(fn() => $g->f->save($id, 2, $this->input($g) + ['annual_outcome' => ['status' => 'award']]));
    }
}
