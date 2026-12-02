<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Aid\ValueObject\PellCashRules;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PellCashRulesTest extends TestCase
{
    private function source(array $facts): array
    {
        return ['id' => EntityId::generate()->value] + $facts;
    }

    private function input(): array
    {
        return [
            'currency' => 'USD', 'period_id' => EntityId::generate()->value, 'first_day' => '2026-09-01',
            'reviewed_on' => '2026-09-05', 'reference' => 'FICTIONAL.COMPLETE.POSITION',
            'credits' => [$this->source(['minor' => 160000, 'reversed_minor' => 0, 'title_iv' => true])],
            'charges' => [$this->source(['minor' => 150000, 'credited_minor' => 0, 'allowable_minor' => 150000])],
            'cash_payments' => [], 'inventory_qualified' => true, 'classification_qualified' => true,
            'lots' => [$this->source(['created_on' => '2026-09-02', 'outstanding_minor' => 10000])],
            'allowability_qualified' => true, 'cash_qualified' => true, 'original_creation_qualified' => true,
            'ordinary_deadline_qualified' => true,
        ];
    }

    private function calculate(array $input): array
    {
        return PellCashRules::position($input, PellCashRules::catalog(2026));
    }

    private function reject(callable $operation): void
    {
        try {
            $operation();
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
            return;
        }
        self::fail('Unqualified or malformed cash sources were accepted.');
    }

    public function testHandbookMixedTitleIvExampleCreatesOneHundredDollarsOfCredit(): void
    {
        $input = $this->input();
        $input['credits'] = [
            $this->source(['minor' => 60000, 'reversed_minor' => 0, 'title_iv' => true]),
            $this->source(['minor' => 100000, 'reversed_minor' => 0, 'title_iv' => true]),
        ];
        $result = $this->calculate($input);
        self::assertSame('160000', $result['title_iv_net_minor']);
        self::assertSame('10000', $result['credit_balance_minor']);
        self::assertSame('10000', $result['outstanding_minor']);
        self::assertSame('2026-09-16', $result['due_on']);
        self::assertSame('payment_required', $result['status']);
    }

    public function testPositiveGenericAccountBalanceDoesNotRemoveTheTitleIvCashObligation(): void
    {
        $input = $this->input();
        $input['charges'][0]['minor'] = 200000;
        $result = $this->calculate($input);
        self::assertSame('40000', $result['account_balance_minor']);
        self::assertSame('10000', $result['outstanding_minor']);
        self::assertSame('payment_required', $result['status']);
    }

    public function testNonTitleIvCreditsAndCashNeverDischargeTheTitleIvObligation(): void
    {
        $input = $this->input();
        $input['credits'][] = $this->source(['minor' => 70000, 'reversed_minor' => 0, 'title_iv' => false]);
        $input['cash_payments'][] = $this->source(['minor' => 70000, 'returned_minor' => 0, 'title_iv' => false]);
        $result = $this->calculate($input);
        self::assertSame('10000', $result['outstanding_minor']);
        self::assertSame('70000', $result['other_net_minor']);
        self::assertSame('70000', $result['other_cash_paid_minor']);
        self::assertSame('-10000', $result['account_balance_minor']);
    }

    public function testAnOrdinaryStudentCreditBalanceIsNotAutomaticallyATitleIvCreditBalance(): void
    {
        $input = $this->input();
        $input['credits'][0]['minor'] = 150000;
        $input['credits'][] = $this->source(['minor' => 10000, 'reversed_minor' => 0, 'title_iv' => false]);
        $input['lots'] = [];
        $result = $this->calculate($input);
        self::assertSame('-10000', $result['account_balance_minor']);
        self::assertSame('0', $result['outstanding_minor']);
        self::assertSame('no_outstanding_credit', $result['status']);
    }

    public function testActualSettledCashAndLinkedReturnsRemainSeparateFromProgramReductions(): void
    {
        $input = $this->input();
        $input['cash_payments'][] = $this->source(['minor' => 10000, 'returned_minor' => 2500, 'title_iv' => true]);
        $input['lots'][0]['outstanding_minor'] = 2500;
        $result = $this->calculate($input);
        self::assertSame('7500', $result['cash_paid_minor']);
        self::assertSame('2500', $result['outstanding_minor']);
        self::assertSame('2026-09-16', $result['due_on']);
        $input['credits'][0]['reversed_minor'] = 10000;
        $input['lots'] = [];
        $result = $this->calculate($input);
        self::assertSame('0', $result['outstanding_minor']);
        self::assertSame('7500', $result['cash_exceeds_current_credit_minor']);
        self::assertSame('reconciliation_required', $result['status']);
        self::assertNull($result['due_on']);
    }

    public function testChargeCreditsUseOnlyTheirActualRemainingAllowableAmount(): void
    {
        $input = $this->input();
        $input['charges'][0]['credited_minor'] = 10000;
        $input['charges'][0]['allowable_minor'] = 140000;
        $input['lots'][0]['outstanding_minor'] = 20000;
        self::assertSame('20000', $this->calculate($input)['outstanding_minor']);
        $input['charges'][0]['allowable_minor'] = 150000;
        $this->reject(fn() => $this->calculate($input));
    }

    public function testOriginalCreationIsNotResetByLaterReviewOrAdditionalCredit(): void
    {
        $input = $this->input();
        $input['reviewed_on'] = '2026-10-01';
        $input['credits'][] = $this->source(['minor' => 5000, 'reversed_minor' => 0, 'title_iv' => true]);
        $input['lots'][] = $this->source(['created_on' => '2026-09-30', 'outstanding_minor' => 5000]);
        $result = $this->calculate($input);
        self::assertTrue($result['overdue']);
        self::assertSame('2026-09-16', $result['due_on']);
        self::assertSame('15000', $result['outstanding_minor']);
        self::assertSame('10000', $result['overdue_minor']);
        self::assertSame('2026-10-14', $result['lots'][1]['due_on']);
        $input['reviewed_on'] = '2026-09-16';
        array_pop($input['credits']);
        array_pop($input['lots']);
        self::assertFalse($this->calculate($input)['overdue']);
    }

    public function testOrdinaryCalendarDeadlinesCoverBeforeAndAfterClassAndYearAndLeapBoundaries(): void
    {
        $catalog = PellCashRules::catalog(2026);
        self::assertSame('2026-09-15', PellCashRules::creditBalanceDueOn('2026-08-25', '2026-09-01', $catalog));
        self::assertSame('2026-09-16', PellCashRules::creditBalanceDueOn('2026-09-02', '2026-09-01', $catalog));
        self::assertSame('2027-01-03', PellCashRules::creditBalanceDueOn('2026-12-20', '2026-12-01', $catalog));
        self::assertSame('2024-03-01', PellCashRules::creditBalanceDueOn('2024-02-16', '2024-02-01', $catalog));
        self::assertSame('2026-08-22', PellCashRules::earliestCreditTermDate('2026-09-01', $catalog));
        self::assertSame('2027-01-04', PellCashRules::codReportingDueOn('2026-12-20', $catalog));
    }

    public function testCumulativeExactAmountsMayExceedOnePortableMoneyEntry(): void
    {
        $input = $this->input();
        $input['charges'] = [];
        $input['credits'] = [
            $this->source(['minor' => Money::MAX_MINOR, 'reversed_minor' => 0, 'title_iv' => true]),
            $this->source(['minor' => Money::MAX_MINOR, 'reversed_minor' => 0, 'title_iv' => true]),
        ];
        $input['lots'] = [
            $this->source(['created_on' => '2026-09-02', 'outstanding_minor' => Money::MAX_MINOR]),
            $this->source(['created_on' => '2026-09-03', 'outstanding_minor' => Money::MAX_MINOR]),
        ];
        self::assertSame('4000000000', $this->calculate($input)['outstanding_minor']);
    }

    public function testAQualifiedOneCentPaymentIsNotSilentlyWaivedAndZeroDoesNotInventCreation(): void
    {
        $input = $this->input();
        $input['credits'][0]['minor'] = 150001;
        $input['lots'][0]['outstanding_minor'] = 1;
        self::assertSame('1', $this->calculate($input)['outstanding_minor']);
        $input['credits'][0]['minor'] = 150000;
        $input['lots'] = [];
        self::assertNull($this->calculate($input)['due_on']);
        self::assertSame('no_outstanding_credit', $this->calculate($input)['status']);
    }

    public function testMissingOriginalCreationUnknownSpecialTimingAndUnqualifiedSourcesAreRejected(): void
    {
        $input = $this->input();
        $this->reject(fn() => $this->calculate(array_replace($input, ['lots' => []])));
        $future = $input;
        $future['lots'][0]['created_on'] = '2026-09-06';
        $this->reject(fn() => $this->calculate($future));
        $duplicate = $input;
        $duplicate['lots'][] = $duplicate['lots'][0];
        $this->reject(fn() => $this->calculate($duplicate));
        foreach (array_keys($input) as $key) {
            if (str_ends_with($key, '_qualified')) {
                $this->reject(fn() => $this->calculate(array_replace($input, [$key => false])));
            }
        }
        $this->reject(fn() => $this->calculate(array_replace($input, ['currency' => 'EUR'])));
        $this->reject(fn() => PellCashRules::catalog(2027));
        $catalog = PellCashRules::catalog(2026);
        $catalog['ordinary_credit_balance_days'] = 30;
        $this->reject(fn() => PellCashRules::position($input, $catalog));
        $catalog = PellCashRules::catalog(2026);
        $catalog['cod_reporting_days'] = 15.0;
        $this->reject(fn() => PellCashRules::position($input, $catalog));
        self::assertSame($this->calculate($input), PellCashRules::position(
            $input,
            array_reverse(PellCashRules::catalog(2026), preserve_keys: true),
        ));
    }

    public function testDuplicateMalformedFloatingAndImpossibleSourceReductionsAreRejected(): void
    {
        $input = $this->input();
        $input['charges'][0]['id'] = $input['credits'][0]['id'];
        $this->reject(fn() => $this->calculate($input));
        foreach ([0, 1.01, '100', -1, Money::MAX_MINOR + 1] as $bad) {
            $input = $this->input();
            $input['credits'][0]['minor'] = $bad;
            $this->reject(fn() => $this->calculate($input));
        }
        $input = $this->input();
        $input['cash_payments'][] = $this->source(['minor' => 1, 'returned_minor' => 2, 'title_iv' => true]);
        $this->reject(fn() => $this->calculate($input));
        $input = $this->input();
        $input['credits'][0]['title_iv'] = 'true';
        $this->reject(fn() => $this->calculate($input));
    }

    public function testSharedInventoryBoundAppliesAcrossAllGroupsAndInputsStayUnchanged(): void
    {
        $input = $this->input();
        $original = $input;
        $this->calculate($input);
        self::assertSame($original, $input);
        for ($i = 0; $i < PellCashRules::MAX_ITEMS; ++$i) {
            $input['credits'][] = $this->source(['minor' => 1, 'reversed_minor' => 0, 'title_iv' => false]);
        }
        $this->reject(fn() => $this->calculate($input));
    }
}
