<?php

declare(strict_types=1);

namespace Domain\Finance\Service;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Finance\Enum\ChargeSource;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Enum\PaymentMethod;
use InvalidArgumentException;

/**
 * Works out one student's Form 1098-T amounts for a calendar year from recorded account postings. It is pure: the
 * caller supplies every posting through the end of the year and the staff classifications of manual charges.
 *
 * Box 1 follows the IRS payments-received method with payments applied to qualified charges first: the amount of
 * qualified charges covered by net payments is measured at the end of each year, never above the qualified charges
 * billed by then, and box 1 is the growth in that covered amount during the year. A fall in the covered amount (a
 * refund of an earlier year's payment, or a credit on an earlier year's charge) is reported in box 4 instead.
 */
final readonly class TaxForm1098TCalculator
{
    public const string CURRENCY = 'USD';
    public const int LINES = 400;

    /** Charges posted by billing rules for tuition and required fees; staff decide each manual charge. */
    public const array QUALIFIED_SOURCES = [
        ChargeSource::TermTuition->value, ChargeSource::CreditTuition->value, ChargeSource::Section->value,
        ChargeSource::TermFee->value, ChargeSource::CreditFee->value,
    ];

    public const array SCHOLARSHIP_METHODS = [PaymentMethod::Scholarship->value, PaymentMethod::Grant->value];

    public function __construct(private DateTimeZone $zone)
    {
    }

    /** The first UTC instant of the institution's calendar year, as stored on postings. */
    public function startOf(int $year): string
    {
        if ($year < 2000 || $year > 9998) {
            throw new InvalidArgumentException('Choose a tax year from 2000.');
        }
        return new DateTimeImmutable(sprintf('%04d-01-01 00:00:00', $year), $this->zone)
            ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * @param list<array<string,mixed>> $rows Postings of every account of one student recorded before the end of the
     *     year: operation_id, account_id, type, amount_minor, currency, recorded_at, reversed, reversed_at,
     *     payment_method, charge_source, corrects_operation_id, source_operation_id, term_code, term_starts_on.
     * @param array<string,bool> $classified Latest staff decision for a manual charge, keyed account:operation.
     * @return array<string,mixed>
     */
    public function calculate(int $year, array $rows, array $classified): array
    {
        $start = $this->startOf($year);
        $end = $this->startOf($year + 1);
        $byOperation = [];
        $otherCurrency = false;
        foreach ($rows as $row) {
            if ($row['currency'] !== self::CURRENCY) {
                $otherCurrency = true;
                continue;
            }
            $byOperation[$row['account_id'] . ':' . $row['operation_id']] = $row;
        }
        $qualifiedBefore = $qualifiedThrough = $paidBefore = $paidThrough = 0;
        $scholarships = $scholarshipReductions = 0;
        $nextYearCharges = false;
        $lines = [];
        $nextStart = sprintf('%04d-01-01', $year + 1);
        $nextMarch = sprintf('%04d-03-31', $year + 1);
        foreach ($byOperation as $row) {
            $kind = $this->kind($row, $byOperation, $classified);
            if ($kind === null) {
                $lines[] = $this->line($row, 'not_counted', $row['recorded_at'], (int) $row['amount_minor'], $start);
                continue;
            }
            $amount = (int) $row['amount_minor'];
            $events = [[$row['recorded_at'], $amount]];
            if ((int) $row['reversed'] === 1 && is_string($row['reversed_at']) && $row['reversed_at'] < $end) {
                $events[] = [$row['reversed_at'], -$amount];
            }
            foreach ($events as [$at, $signed]) {
                if ($at >= $end) {
                    continue;
                }
                $effect = in_array($kind, ['charge_credit', 'refund'], true) ? -$signed : $signed;
                if (in_array($kind, ['qualified_charge', 'charge_credit'], true)) {
                    $qualifiedThrough += $effect;
                    $qualifiedBefore += $at < $start ? $effect : 0;
                } else {
                    $paidThrough += $effect;
                    $paidBefore += $at < $start ? $effect : 0;
                }
                if ($kind === 'scholarship' && $at >= $start) {
                    if ($row['recorded_at'] >= $start) {
                        $scholarships += $signed;
                    } else {
                        $scholarshipReductions -= $signed;
                    }
                }
                if (
                    $kind === 'qualified_charge' && $at >= $start && $signed > 0
                    && !((int) $row['reversed'] === 1 && is_string($row['reversed_at']) && $row['reversed_at'] < $end)
                    && is_string($row['term_starts_on'] ?? null)
                    && $row['term_starts_on'] >= $nextStart && $row['term_starts_on'] <= $nextMarch
                ) {
                    $nextYearCharges = true;
                }
                $lines[] = $this->line($row, $kind, $at, $signed, $start);
            }
        }
        $coveredBefore = max(0, min($paidBefore, $qualifiedBefore));
        $covered = max(0, min($paidThrough, $qualifiedThrough));
        $box1 = max(0, $covered - $coveredBefore);
        $box4 = max(0, $coveredBefore - $covered);
        $box5 = max(0, $scholarships);
        $box6 = max(0, $scholarshipReductions);
        $lines = array_values(array_filter($lines, static fn(array $line): bool => $line['this_year']));
        usort($lines, static fn(array $a, array $b): int => [$a['at'], $a['operation_id']]
            <=> [$b['at'], $b['operation_id']]);
        $truncated = count($lines) > self::LINES;
        return [
            'box1' => $box1, 'box4' => $box4, 'box5' => $box5, 'box6' => $box6,
            'box7' => $box1 > 0 && $nextYearCharges,
            'reportable' => $box1 + $box4 + $box5 + $box6 > 0,
            'other_currency' => $otherCurrency,
            'summary' => [
                'qualified_billed_before' => $qualifiedBefore, 'qualified_billed_through' => $qualifiedThrough,
                'paid_before' => $paidBefore, 'paid_through' => $paidThrough,
                'covered_before' => $coveredBefore, 'covered_through' => $covered,
            ],
            'lines' => array_slice($lines, 0, self::LINES),
            'lines_truncated' => $truncated,
        ];
    }

    /**
     * What a posting counts toward: a qualified charge, a credit on one, a payment (scholarships and grants are
     * payments too), a refund, or nothing.
     *
     * @param array<string,array<string,mixed>> $all
     * @param array<string,bool> $classified
     */
    private function kind(array $row, array $all, array $classified): ?string
    {
        return match ($row['type']) {
            EntryType::Charge->value => $this->qualified($row, $all, $classified) ? 'qualified_charge' : null,
            EntryType::ChargeCredit->value => is_string($row['source_operation_id'] ?? null)
            && isset($all[$row['account_id'] . ':' . $row['source_operation_id']])
            && $this->qualified($all[$row['account_id'] . ':' . $row['source_operation_id']], $all, $classified)
            ? 'charge_credit' : null,
            // A credit balance brought forward from another system is not money received in the year.
            EntryType::Payment->value => $row['payment_method'] === PaymentMethod::BalanceForward->value ? null
            : (in_array($row['payment_method'], self::SCHOLARSHIP_METHODS, true) ? 'scholarship' : 'payment'),
            EntryType::Refund->value => 'refund',
            default => null,
        };
    }

    /**
     * A charge is qualified by its billing source; a manual charge only by its latest staff classification. A
     * correction keeps the classification of the charge it replaced.
     *
     * @param array<string,array<string,mixed>> $all
     * @param array<string,bool> $classified
     */
    public function qualified(array $row, array $all, array $classified): bool
    {
        $root = $row;
        for ($depth = 0; is_string($root['corrects_operation_id'] ?? null) && $depth < 50; $depth++) {
            $parent = $all[$root['account_id'] . ':' . $root['corrects_operation_id']] ?? null;
            if ($parent === null) {
                break;
            }
            $root = $parent;
        }
        $source = $root['charge_source'] ?? $row['charge_source'] ?? null;
        if (in_array($source, self::QUALIFIED_SOURCES, true)) {
            return true;
        }
        return $source === ChargeSource::Manual->value
        && ($classified[$root['account_id'] . ':' . $root['operation_id']] ?? false);
    }

    /** @return array<string,mixed> */
    private function line(array $row, string $kind, string $at, int $signed, string $start): array
    {
        return [
            'operation_id' => $row['operation_id'], 'account_id' => $row['account_id'], 'type' => $row['type'],
            'kind' => $kind, 'at' => $at, 'amount_minor' => $signed,
            'reversal' => $signed < 0, 'this_year' => $at >= $start,
            'term_code' => $row['term_code'] ?? null,
            'manual' => ($row['charge_source'] ?? null) === ChargeSource::Manual->value
                && $row['type'] === EntryType::Charge->value,
            'method' => $row['payment_method'] ?? null,
        ];
    }
}
