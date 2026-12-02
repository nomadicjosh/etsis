<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\PellHeldReturnRules;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellHeldReturnFixture;

final class PellHeldReturnTest extends TestCase
{
    private function fixture(bool $zero = false, int $approved = 319750, int $charge = 10000): PellHeldReturnFixture
    {
        require_once dirname(__DIR__) . '/Support/PellHeldReturnFixture.php';
        return new PellHeldReturnFixture($zero, $approved, $charge);
    }

    private function refuses(array $arguments): void
    {
        try {
            PellHeldReturnRules::calculate(...$arguments);
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
            return;
        }
        self::fail('An unsupported institution-held return plan succeeded.');
    }

    public function testActualHeldExcessPreservesOriginalCreditsMoneyAndRemainingCashDeadlines(): void
    {
        $f = $this->fixture();
        $p = $f->revision->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $before = $s->sql->rows('sis_history_events');
        $arguments = $f->arguments();
        $result = PellHeldReturnRules::calculate(...$arguments);
        self::assertSame('institution_held', $result['source_kind']);
        self::assertNull($result['payment_id']);
        self::assertSame(350000, $result['net_before_minor']);
        self::assertSame(319750, $result['net_after_minor']);
        self::assertSame(0, $result['remaining_excess_minor']);
        self::assertSame(30250, $result['lot_reduction_minor']);
        self::assertSame('309750', $result['cash_after']['outstanding_minor']);
        self::assertSame($result['cash_before']['lots'][0]['id'], $result['cash_after']['lots'][0]['id']);
        self::assertSame(
            $result['cash_before']['lots'][0]['created_on'],
            $result['cash_after']['lots'][0]['created_on']
        );
        self::assertSame($result['cash_before']['lots'][0]['due_on'], $result['cash_after']['lots'][0]['due_on']);
        self::assertTrue($result['postable']);
        self::assertSame('0', $result['independent_funding_required_minor']);
        self::assertSame([], $arguments['definition']['cash_ids']);
        self::assertSame(369750, $arguments['definition']['total_minor']);
        self::assertSame(350000, $arguments['definition']['financial_actions'][0]['amount_minor']);
        self::assertSame($before, $s->sql->rows('sis_history_events'));
    }

    public function testPartialReturnKeepsItsExactResidualExcessAndCashLot(): void
    {
        $f = $this->fixture();
        $r = PellHeldReturnRules::calculate(...$f->arguments(10000));
        self::assertSame(20250, $r['remaining_excess_minor']);
        self::assertSame(340000, $r['net_after_minor']);
        self::assertSame('330000', $r['cash_after']['outstanding_minor']);
        self::assertTrue($r['postable']);
    }

    public function testAReviewAfterTheOriginalCashDeadlineKeepsTheRemainingAmountOverdue(): void
    {
        $a = $this->fixture()->arguments();
        $a['cash']['reviewed_on'] = '2027-02-01';
        $r = PellHeldReturnRules::calculate(...$a);
        self::assertTrue($r['cash_before']['overdue']);
        self::assertTrue($r['cash_after']['overdue']);
        self::assertSame($r['cash_before']['due_on'], $r['cash_after']['due_on']);
        self::assertSame('309750', $r['cash_after']['overdue_minor']);
    }

    public function testMultipleActualCreditsRequireExplicitOriginalCreditAndCashLotAllocations(): void
    {
        require_once dirname(__DIR__) . '/Support/PellPostingFixture.php';
        require_once dirname(__DIR__) . '/Support/PellHeldReturnFixture.php';
        $p = new \Tests\Support\PellPostingFixture();
        $p->save(200000);
        $p->save(150000);
        $f = new PellHeldReturnFixture(posted: $p);
        $a = $f->arguments();
        $actions = $a['definition']['financial_actions'];
        $a['credits'] = [['id' => $actions[0]['id'], 'amount_minor' => 15000],
            ['id' => $actions[1]['id'], 'amount_minor' => 15250]];
        $a['lots'] = [['id' => $a['cash']['lots'][0]['id'], 'amount_minor' => 10000],
            ['id' => $a['cash']['lots'][1]['id'], 'amount_minor' => 20250]];
        $r = PellHeldReturnRules::calculate(...$a);
        self::assertCount(2, $r['credit_allocations']);
        self::assertSame([15000, 15250], array_column($r['credit_allocations'], 'amount_minor'));
        self::assertSame(30250, $r['lot_reduction_minor']);
        self::assertSame('309750', $r['cash_after']['outstanding_minor']);
        self::assertTrue($r['postable']);
    }

    public function testAZeroAllocationDoesNotInventStudentDebtToCoverTheOriginalTuition(): void
    {
        $f = $this->fixture(zero: true);
        $r = PellHeldReturnRules::calculate(...$f->arguments(350000));
        self::assertSame(0, $r['net_after_minor']);
        self::assertSame('0', $r['cash_after']['outstanding_minor']);
        self::assertSame('10000', $r['independent_funding_required_minor']);
        self::assertSame('0', $r['recipient_resolution_required_minor']);
        self::assertFalse($r['postable']);
    }

    public function testAnActualSeparateNonTitleIvCreditCanCoverTuitionBeforeTheHeldReturn(): void
    {
        $f = $this->fixture(zero: true);
        $p = $f->revision->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $account = $s->accounts->get(new AccountId($p->account->value));
        $account->post(EntityId::generate(), EntryType::Payment, new Money(10000, 'USD'), $s->access->actor, true);
        $s->transactions->run(fn() => $s->accounts->save($account, $s->financialCommands()->context(
            $s->access->actor,
            EntityId::generate(),
            'Fictional actual separately received non-Title-IV tuition funding.'
        )));
        $r = PellHeldReturnRules::calculate(...$f->arguments(350000));
        self::assertSame('0', $r['independent_funding_required_minor']);
        self::assertSame('0', $r['cash_after']['account_balance_minor']);
        self::assertSame('0', $r['cash_after']['outstanding_minor']);
        self::assertTrue($r['postable']);
    }

    public function testNoChargeAndActualZeroAllocationPermitTheCompleteHeldCashReturn(): void
    {
        $f = $this->fixture(zero: true, charge: 0);
        $r = PellHeldReturnRules::calculate(...$f->arguments(350000));
        self::assertSame(350000, $r['lot_reduction_minor']);
        self::assertSame([], $r['cash_after']['lots']);
        self::assertTrue($r['postable']);
    }

    public function testActualRecipientCashRequiresItsOwnResolutionBeforeTheWholeCreditCanBeReturned(): void
    {
        require_once dirname(__DIR__) . '/Support/PellCashPaymentFixture.php';
        require_once dirname(__DIR__) . '/Support/PellHeldReturnFixture.php';
        $cash = new \Tests\Support\PellCashPaymentFixture();
        $input = $cash->input();
        $payment = $cash->confirm($cash->review($input), $input);
        $held = new PellHeldReturnFixture(zero: true, posted: $cash->posting);
        $before = $cash->ledger->load(new EntityId($payment['id']));
        $r = PellHeldReturnRules::calculate(...$held->arguments(20000));
        self::assertSame('5000', $r['recipient_resolution_required_minor']);
        self::assertSame('15000', $r['independent_funding_required_minor']);
        self::assertSame(5000, $r['lot_reduction_minor']);
        self::assertFalse($r['postable']);
        self::assertSame($before, $cash->ledger->load(new EntityId($payment['id'])));
    }

    public function testTuitionFundedCreditsHaveNoFictitiousRecipientCashLot(): void
    {
        $f = $this->fixture(zero: true, charge: 350000);
        $a = $f->arguments(350000);
        self::assertSame([], $a['lots']);
        $r = PellHeldReturnRules::calculate(...$a);
        self::assertSame(0, $r['lot_reduction_minor']);
        self::assertSame('350000', $r['independent_funding_required_minor']);
        self::assertFalse($r['postable']);
        $p = $f->revision->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $account = $s->accounts->get(new AccountId($p->account->value));
        $account->post(EntityId::generate(), EntryType::Payment, new Money(350000, 'USD'), $s->access->actor, true);
        $s->transactions->run(fn() => $s->accounts->save($account, $s->financialCommands()->context(
            $s->access->actor,
            EntityId::generate(),
            'Fictional actual separate funding covering the original tuition.'
        )));
        $r = PellHeldReturnRules::calculate(...$f->arguments(350000));
        self::assertSame([], $r['cash_before']['lots']);
        self::assertSame([], $r['cash_after']['lots']);
        self::assertSame('0', $r['cash_after']['account_balance_minor']);
        self::assertTrue($r['postable']);
    }

    public function testTheCurrentAllocationDoesNotPermitReturningAnApprovedEligibleAmount(): void
    {
        $a = $this->fixture()->arguments();
        $a['credits'][0]['amount_minor'] = 50000;
        $a['lots'][0]['amount_minor'] = 50000;
        $this->refuses($a);
    }

    public function testAChangedCashReductionCannotHideTheGenuineCurrentCreditNet(): void
    {
        $a = $this->fixture()->arguments();
        $a['cash']['credits'][0]['reversed_minor'] = 1;
        $a['cash']['lots'][0]['outstanding_minor']--;
        $this->refuses($a);
    }

    public function testMissingOrSupersededAllocationCannotSupportAnActualHeldReturn(): void
    {
        $a = $this->fixture()->arguments();
        $missing = $a;
        $missing['definition']['paid_allocation'] = null;
        $this->refuses($missing);
        $superseded = $a;
        $superseded['definition']['paid_revision']['id'] = EntityId::generate()->value;
        $this->refuses($superseded);
    }

    public function testOriginalSourcePeriodAndCashDateCannotBeSubstituted(): void
    {
        $a = $this->fixture()->arguments();
        $changed = $a;
        $changed['sourceId'] = EntityId::generate()->value;
        $this->refuses($changed);
        foreach (
            ['period_id' => EntityId::generate()->value, 'first_day' => '2027-01-01',
            'reviewed_on' => '2027-01-05'] as $key => $value
        ) {
            $changed = $a;
            $changed['cash'][$key] = $value;
            $this->refuses($changed);
        }
    }

    public function testTheRetainedAllocationSnapshotDoesNotReplenishARealEarlierReturn(): void
    {
        require_once dirname(__DIR__) . '/Support/PellCashProgramReturnFixture.php';
        require_once dirname(__DIR__) . '/Support/PellHeldReturnFixture.php';
        $cash = new \Tests\Support\PellCashProgramReturnFixture();
        $input = $cash->input(2000);
        $cash->confirm($cash->review($input), $input);
        $p = $cash->bank->f->posting;
        $held = new PellHeldReturnFixture(zero: true, posted: $p);
        $s = $p->p->f->sap->sap->aid->g->sis;
        $input = $cash->input(3000, 'FICTIONAL.SECOND.ACTUAL.RETURN');
        $cash->confirm(
            $cash->review($input),
            $input,
            version: $cash->bank->f->ledger->load($cash->bank->payment)['version'],
            position: $s->accounts->get(new AccountId($p->account->value))->playhead(),
            award: $p->p->ledger->load($p->award)['version']
        );
        $a = $held->arguments(18000);
        self::assertSame(18000, $a['definition']['paid_allocation']['preview']['net_minor']);
        $this->refuses($a);
        $r = PellHeldReturnRules::calculate(...$held->arguments(15000));
        self::assertSame(15000, $r['net_before_minor']);
        self::assertSame(0, $r['net_after_minor']);
        self::assertSame('10000', $r['independent_funding_required_minor']);
    }

    public function testIncompleteAndForgedCreditOrLotChoicesAreRejected(): void
    {
        $a = $this->fixture()->arguments();
        $cases = [];
        $cases[] = array_replace($a, ['credits' => []]);
        $cases[] = array_replace($a, ['credits' => [...$a['credits'], ...$a['credits']]]);
        $cases[] = array_replace($a, ['lots' => []]);
        $cases[] = array_replace($a, ['lots' => [...$a['lots'], ...$a['lots']]]);
        $cases[] = array_replace($a, ['financial' => []]);
        $changed = $a;
        $changed['credits'][0]['id'] = EntityId::generate()->value;
        $cases[] = $changed;
        $changed = $a;
        $changed['credits'][0]['amount_minor'] = 30251;
        $cases[] = $changed;
        $changed = $a;
        $changed['lots'][0]['id'] = EntityId::generate()->value;
        $cases[] = $changed;
        $changed = $a;
        $changed['cash']['credits'][0]['title_iv'] = false;
        $cases[] = $changed;
        $changed = $a;
        $changed['financial'][0]['gross_minor']--;
        $cases[] = $changed;
        foreach ($cases as $case) {
            $this->refuses($case);
        }
    }

    public function testUnqualifiedFutureYearAndChangedPublicationAreRejected(): void
    {
        $a = $this->fixture()->arguments();
        $a['rules']['cod_required'] = false;
        $this->refuses($a);
        $this->expectException(\InvalidArgumentException::class);
        PellHeldReturnRules::catalog(2027);
    }
}
