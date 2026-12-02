<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Brick\Math\BigInteger;
use DateTimeImmutable;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Qualified cash-position arithmetic. This does not authorize an account credit, refund or bank transfer. */
final class PellCashRules
{
    public const string EDITION = 'fsa-2026-2027-title-iv-cash-2026-12-01';
    public const int MAX_ITEMS = 1000;

    public static function catalog(int $year): array
    {
        if ($year !== 2026) {
            throw new InvalidArgumentException(trans('Qualify the cash-management rules for this award year first.'));
        }
        return [
            'year' => $year,
            'edition' => self::EDITION,
            'standard_credit_term_early_days' => 10,
            'cod_reporting_days' => 15,
            'ordinary_credit_balance_days' => 14,
        ];
    }

    /** Current ordinary substantially-equal credit terms; special timing needs its own qualified rule. */
    public static function earliestCreditTermDate(string $firstDay, array $catalog): string
    {
        self::rules($catalog);
        return self::date($firstDay)
            ->modify('-' . $catalog['standard_credit_term_early_days'] . ' days')->format('Y-m-d');
    }

    /** The source is the actual disbursement date or actual awareness of a required adjustment. */
    public static function codReportingDueOn(string $occurredOn, array $catalog): string
    {
        self::rules($catalog);
        return self::date($occurredOn)->modify('+' . $catalog['cod_reporting_days'] . ' days')->format('Y-m-d');
    }

    /** Actual original creation, never the date of a later review or an additional award. */
    public static function creditBalanceDueOn(string $createdOn, string $firstDay, array $catalog): string
    {
        self::rules($catalog);
        self::date($createdOn);
        self::date($firstDay);
        return self::date(max($createdOn, $firstDay))
            ->modify('+' . $catalog['ordinary_credit_balance_days'] . ' days')->format('Y-m-d');
    }

    private static function rules(array $catalog): void
    {
        if (!is_int($catalog['year'] ?? null)) {
            throw new InvalidArgumentException(trans('Use the exact reviewed cash-management publication.'));
        }
        $expected = self::catalog($catalog['year']);
        LedgerSchema::keys($catalog, array_keys($expected));
        foreach ($expected as $key => $value) {
            if ($catalog[$key] !== $value) {
                throw new InvalidArgumentException(trans('Use the exact reviewed cash-management publication.'));
            }
        }
    }

    private static function date(string $date): DateTimeImmutable
    {
        EligibilityRules::date($date);
        return new DateTimeImmutable($date, new \DateTimeZone('UTC'));
    }

    private static function amount(mixed $amount): BigInteger
    {
        if (!is_int($amount) || $amount < 0 || $amount > Money::MAX_MINOR) {
            throw new InvalidArgumentException(
                trans('Use exact nonnegative USD minor amounts from the actual sources.')
            );
        }
        return BigInteger::of($amount);
    }

    private static function net(#[\SensitiveParameter] array $row, string $gross, string $offset): BigInteger
    {
        $amount = self::amount($row[$gross]);
        $reduction = self::amount($row[$offset]);
        if ($amount->isZero()) {
            throw new InvalidArgumentException(trans('Use an actual positive original monetary source.'));
        }
        if ($reduction->isGreaterThan($amount)) {
            throw new InvalidArgumentException(trans('A source reduction cannot exceed its actual original amount.'));
        }
        return $amount->minus($reduction);
    }

    /**
     * All groups belong to one actual payment period. Classification/allowability and original creation
     * require independent institutional evidence; a receipt method or generic account balance is insufficient.
     * Cumulative amounts are decimal integer strings, so sums remain exact beyond the per-entry Money limit.
     * The caller verifies genuine source operations/lots and the applicable ordinary payment deadline,
     * including any institutional election to pay a subdollar balance. No exception or consent is inferred.
     */
    public static function position(#[\SensitiveParameter] array $input, array $catalog): array
    {
        self::rules($catalog);
        LedgerSchema::keys($input, [
            'currency', 'period_id', 'first_day', 'reviewed_on', 'reference',
            'credits', 'charges', 'cash_payments', 'lots', 'inventory_qualified', 'classification_qualified',
            'allowability_qualified', 'cash_qualified', 'original_creation_qualified', 'ordinary_deadline_qualified',
        ]);
        if ($input['currency'] !== 'USD') {
            throw new InvalidArgumentException(trans('Use the actual USD Title IV payment-period position.'));
        }
        new EntityId($input['period_id']);
        self::date($input['first_day']);
        self::date($input['reviewed_on']);
        SapRules::text($input['reference'], 200);
        foreach (
            [
            'inventory_qualified', 'classification_qualified', 'allowability_qualified', 'cash_qualified',
            'original_creation_qualified', 'ordinary_deadline_qualified',
            ] as $flag
        ) {
            if ($input[$flag] !== true) {
                throw new InvalidArgumentException(
                    trans('Qualify the complete actual cash position and applicable timing.')
                );
            }
        }
        $seen = [];
        $count = 0;
        $titleIv = BigInteger::zero();
        $other = BigInteger::zero();
        $charges = BigInteger::zero();
        $allowable = BigInteger::zero();
        $cash = BigInteger::zero();
        $otherCash = BigInteger::zero();
        foreach (['credits', 'charges', 'cash_payments'] as $group) {
            if (!is_array($input[$group]) || !array_is_list($input[$group])) {
                throw new InvalidArgumentException();
            }
            $count += count($input[$group]);
            if ($count > self::MAX_ITEMS) {
                throw new InvalidArgumentException(
                    trans('Resolve the bounded payment-period inventory before posting.')
                );
            }
            foreach ($input[$group] as $row) {
                if (!is_array($row)) {
                    throw new InvalidArgumentException();
                }
                $keys = match ($group) {
                    'credits' => ['id', 'minor', 'reversed_minor', 'title_iv'],
                    'charges' => ['id', 'minor', 'credited_minor', 'allowable_minor'],
                    'cash_payments' => ['id', 'minor', 'returned_minor', 'title_iv'],
                };
                LedgerSchema::keys($row, $keys);
                new EntityId($row['id']);
                if (isset($seen[$row['id']])) {
                    throw new InvalidArgumentException(trans('Do not count an actual cash or charge source twice.'));
                }
                $seen[$row['id']] = true;
                if ($group === 'credits') {
                    if (!is_bool($row['title_iv'])) {
                        throw new InvalidArgumentException();
                    }
                    $net = self::net($row, 'minor', 'reversed_minor');
                    if ($row['title_iv']) {
                        $titleIv = $titleIv->plus($net);
                    } else {
                        $other = $other->plus($net);
                    }
                } elseif ($group === 'charges') {
                    $net = self::net($row, 'minor', 'credited_minor');
                    $permitted = self::amount($row['allowable_minor']);
                    if ($permitted->isGreaterThan($net)) {
                        throw new InvalidArgumentException(
                            trans('Allowable charges cannot exceed the actual net source charge.')
                        );
                    }
                    $charges = $charges->plus($net);
                    $allowable = $allowable->plus($permitted);
                } else {
                    if (!is_bool($row['title_iv'])) {
                        throw new InvalidArgumentException();
                    }
                    $net = self::net($row, 'minor', 'returned_minor');
                    if ($row['title_iv']) {
                        $cash = $cash->plus($net);
                    } else {
                        $otherCash = $otherCash->plus($net);
                    }
                }
            }
        }
        $credit = BigInteger::max(BigInteger::zero(), $titleIv->minus($allowable));
        $outstanding = BigInteger::max(BigInteger::zero(), $credit->minus($cash));
        $cashExcess = BigInteger::max(BigInteger::zero(), $cash->minus($credit));
        if (
            !is_array($input['lots']) || !array_is_list($input['lots']) ||
            $count + count($input['lots']) > self::MAX_ITEMS
        ) {
            throw new InvalidArgumentException(trans('Use the bounded actual remaining credit-balance lots.'));
        }
        $lots = [];
        $lotIds = [];
        $lotTotal = BigInteger::zero();
        $overdue = BigInteger::zero();
        $due = null;
        foreach ($input['lots'] as $lot) {
            LedgerSchema::keys($lot, ['id', 'created_on', 'outstanding_minor']);
            new EntityId($lot['id']);
            self::date($lot['created_on']);
            $minor = self::amount($lot['outstanding_minor']);
            if (isset($lotIds[$lot['id']]) || $minor->isZero() || $lot['created_on'] > $input['reviewed_on']) {
                throw new InvalidArgumentException(trans('Retain distinct genuine outstanding credit-balance lots.'));
            }
            $lotIds[$lot['id']] = true;
            $date = self::creditBalanceDueOn($lot['created_on'], $input['first_day'], $catalog);
            $late = $input['reviewed_on'] > $date;
            $lotTotal = $lotTotal->plus($minor);
            if ($late) {
                $overdue = $overdue->plus($minor);
            }
            $due = $due === null ? $date : min($due, $date);
            $lots[] = $lot + ['due_on' => $date, 'overdue' => $late];
        }
        if (!$lotTotal->isEqualTo($outstanding)) {
            throw new InvalidArgumentException(
                trans('Reconcile every actual remaining credit-balance lot to the cash position.')
            );
        }
        return [
            'currency' => 'USD',
            'title_iv_net_minor' => (string) $titleIv,
            'other_net_minor' => (string) $other,
            'net_charges_minor' => (string) $charges,
            'allowable_charges_minor' => (string) $allowable,
            'credit_balance_minor' => (string) $credit,
            'cash_paid_minor' => (string) $cash,
            'other_cash_paid_minor' => (string) $otherCash,
            'outstanding_minor' => (string) $outstanding,
            'cash_exceeds_current_credit_minor' => (string) $cashExcess,
            'account_balance_minor' => (string) $charges->minus($titleIv)->minus($other)->plus($cash)->plus($otherCash),
            'due_on' => $due,
            'lots' => $lots,
            'overdue_minor' => (string) $overdue,
            'overdue' => !$overdue->isZero(),
            'status' => !$cashExcess->isZero() ? 'reconciliation_required'
                : ($outstanding->isZero() ? 'no_outstanding_credit' : 'payment_required'),
        ];
    }
}
