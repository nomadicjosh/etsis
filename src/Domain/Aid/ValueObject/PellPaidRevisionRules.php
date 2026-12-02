<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** A recorded revised calculation preserves funded authority and requires separate cash/federal clearance. */
final class PellPaidRevisionRules
{
    public const array FLAGS = ['calculation_qualified', 'inventory_qualified', 'financial_qualified',
        'cash_obligations_qualified', 'federal_followup_qualified', 'no_new_funds_qualified', 'qualified'];
    public const array INPUT = ['context_id', 'source_token', 'effective_on', 'reference', ...self::FLAGS];

    public static function input(#[\SensitiveParameter] array $input): void
    {
        LedgerSchema::keys($input, self::INPUT);
        new EntityId($input['context_id']);
        SapRules::text($input['source_token'], 4096);
        EligibilityRules::date($input['effective_on']);
        SapRules::text($input['reference'], 200);
        foreach (self::FLAGS as $flag) {
            if ($input[$flag] !== true) {
                throw new InvalidArgumentException(trans('Qualify the revised calculation, original local money ' .
                    'and remaining cash and federal responsibilities.'));
            }
        }
    }

    public static function calculations(#[\SensitiveParameter] array $records, string $today): array
    {
        $inventory = $cases = [];
        $year = $manifest = null;
        foreach ($records as $record) {
            $inventory[] = PellYearReview::position($record);
            $d = $record['definition'];
            $p = $d['pell_review'] ?? null;
            if ($d['voided'] || $p === null) {
                continue;
            }
            $r = $p['recalculation'] ?? null;
            $a = $r['annual_outcome'] ?? null;
            if (
                $d['outcome'] !== 'clear' || $p['outcome'] !== 'clear' || $r === null ||
                ($r['year_review'] ?? null) === null || $a === null ||
                ($manifest !== null && LedgerSchema::hash($manifest) !== LedgerSchema::hash($r['year_review'])) ||
                ($year !== null && $year !== $d['year'])
            ) {
                throw new InvalidArgumentException(trans('Use the complete current recorded annual recalculation.'));
            }
            $manifest = $r['year_review'];
            $year = $d['year'];
            $cases[] = PellYearReview::position($record) + ['pursuit_id' => $d['pursuit_id'],
                'program' => $d['program'], 'period' => $d['period'], 'calculated_on' => $r['reviewed_on'],
                'annual_outcome' => $a['result'], 'scheduled' => array_intersect_key(
                    $p['scheduled_review']['result'],
                    array_flip(['scheduled_numerator', 'scheduled_denominator'])
                ),
                'term' => array_intersect_key(
                    $p['term_review']['result'],
                    array_flip(['term_numerator', 'term_denominator', 'term_display_minor'])
                ),
                'rules' => ['scheduled' => $p['scheduled_review']['rules']['edition'],
                    'term' => $p['term_review']['rules']['edition'], 'outcome' => $a['rules']['edition']],
                'rounding_basis' => ['calendar' => $p['cost_review']['calendar'],
                    'intensity_percent' => $p['term_review']['result']['intensity_percent'],
                    'term_divisor' => $p['term_review']['result']['term_divisor'],
                    'term_role' => $p['term_review']['term_role']]];
        }
        usort($cases, static fn(array $a, array $b): int => $a['id'] <=> $b['id']);
        usort($inventory, static fn(array $a, array $b): int => $a['id'] <=> $b['id']);
        if ($manifest === null || array_column($cases, 'id') !== $manifest['case_ids']) {
            throw new InvalidArgumentException();
        }
        $sources = ['year' => $year, 'reviewed_on' => $today, 'manifest_id' => $manifest['operation_id'],
            'inventory' => $inventory, 'cases' => $cases];
        self::sources($sources);
        return $sources;
    }

    public static function sources(#[\SensitiveParameter] array $s): void
    {
        LedgerSchema::keys($s, ['year', 'reviewed_on', 'manifest_id', 'inventory', 'cases']);
        EligibilityRules::catalog($s['year']);
        EligibilityRules::date($s['reviewed_on']);
        new EntityId($s['manifest_id']);
        if (
            !is_array($s['inventory']) || !array_is_list($s['inventory']) || count($s['inventory']) > 20 ||
            !is_array($s['cases']) || !array_is_list($s['cases']) || count($s['cases']) < 1 || count($s['cases']) > 6
        ) {
            throw new InvalidArgumentException();
        }
        $positions = [];
        foreach ($s['inventory'] as $position) {
            FederalExchangeRules::position($position);
            if (isset($positions[$position['id']])) {
                throw new InvalidArgumentException();
            }
            $positions[$position['id']] = $position;
        }
        $periods = $seen = [];
        foreach ($s['cases'] as $c) {
            LedgerSchema::keys($c, ['id', 'version', 'event_id', 'source_hash', 'pursuit_id', 'program',
                'period', 'calculated_on', 'annual_outcome', 'scheduled', 'term', 'rules', 'rounding_basis']);
            if (
                isset($seen[$c['id']]) || LedgerSchema::hash(array_intersect_key($c, array_flip([
                'id', 'version', 'event_id', 'source_hash']))) !== LedgerSchema::hash($positions[$c['id']] ?? null)
            ) {
                throw new InvalidArgumentException();
            }
            $seen[$c['id']] = true;
            new EntityId($c['pursuit_id']);
            LedgerSchema::keys($c['program'], ['id', 'code', 'title']);
            new EntityId($c['program']['id']);
            SapRules::text($c['program']['code'], 100);
            SapRules::text($c['program']['title'], 500);
            LedgerSchema::keys($c['period'], ['id', 'code', 'starts_on', 'ends_on']);
            new EntityId($c['period']['id']);
            SapRules::text($c['period']['code'], 100);
            foreach (['starts_on', 'ends_on'] as $key) {
                EligibilityRules::date($c['period'][$key]);
            }
            EligibilityRules::date($c['calculated_on']);
            LedgerSchema::keys($c['annual_outcome'], ['status', 'reason']);
            LedgerSchema::keys($c['scheduled'], ['scheduled_numerator', 'scheduled_denominator']);
            LedgerSchema::keys($c['term'], ['term_numerator', 'term_denominator', 'term_display_minor']);
            LedgerSchema::keys($c['rules'], ['scheduled', 'term', 'outcome']);
            $rounding = $c['rounding_basis'];
            LedgerSchema::keys($rounding, ['calendar', 'intensity_percent', 'term_divisor', 'term_role']);
            if (
                !in_array($rounding['calendar'], ['semester', 'quarter'], true) ||
                !is_int($rounding['intensity_percent']) || $rounding['intensity_percent'] < 50 ||
                $rounding['intensity_percent'] > 100 ||
                $rounding['term_divisor'] !== ($rounding['calendar'] === 'semester' ? 2 : 3) ||
                !in_array($rounding['term_role'], $rounding['calendar'] === 'semester'
                    ? ['fall', 'spring'] : ['fall', 'winter', 'spring'], true)
            ) {
                throw new InvalidArgumentException();
            }
            foreach ($c['rules'] as $edition) {
                SapRules::text($edition, 100);
            }
            foreach (['scheduled', 'term'] as $kind) {
                foreach (['numerator', 'denominator'] as $part) {
                    $value = $c[$kind][$kind . '_' . $part];
                    if (
                        !is_string($value) || strlen($value) > 100 ||
                        preg_match('/^(?:0|[1-9][0-9]*)$/D', $value) !== 1 ||
                        ($part === 'denominator' && $value === '0')
                    ) {
                        throw new InvalidArgumentException();
                    }
                }
            }
            $scheduled = BigRational::ofFraction(
                $c['scheduled']['scheduled_numerator'],
                $c['scheduled']['scheduled_denominator']
            );
            $term = BigRational::ofFraction($c['term']['term_numerator'], $c['term']['term_denominator']);
            $amount = $c['term']['term_display_minor'];
            if (
                $c['calculated_on'] > $s['reviewed_on'] || $c['period']['starts_on'] >= $c['period']['ends_on'] ||
                isset($periods[$c['period']['id']]) || !is_int($amount) || $amount < 0 || $amount > 99999999 ||
                $scheduled->isNegative() || $term->isNegative() ||
                $term->compareTo($scheduled->multipliedBy($rounding['intensity_percent'])
                    ->dividedBy(100 * $rounding['term_divisor'])) !== 0 ||
                $term->toScale(0, RoundingMode::HalfUp)->toInt() !== $amount ||
                !in_array($c['annual_outcome']['status'], ['award', 'no_award'], true) ||
                ($c['annual_outcome']['status'] === 'no_award' &&
                    (!in_array($c['annual_outcome']['reason'], ['sai_ceiling', 'below_minimum'], true) ||
                        !$scheduled->isZero() || !$term->isZero())) ||
                ($c['annual_outcome']['status'] === 'award' && ($c['annual_outcome']['reason'] !== null ||
                    $scheduled->compareTo(0) <= 0))
            ) {
                throw new InvalidArgumentException();
            }
            foreach ($periods as $prior) {
                if (
                    $c['period']['starts_on'] <= $prior['ends_on'] &&
                    $c['period']['ends_on'] >= $prior['starts_on']
                ) {
                    throw new InvalidArgumentException();
                }
            }
            $periods[$c['period']['id']] = $c['period'];
        }
    }
    public static function revision(#[\SensitiveParameter] array $r): void
    {
        LedgerSchema::keys($r, ['id', 'on', 'effective_on', 'supersedes_id', 'reference', 'qualifications',
            'basis', 'preview']);
        new EntityId($r['id']);
        if ($r['supersedes_id'] !== null) {
            new EntityId($r['supersedes_id']);
        }
        EligibilityRules::date($r['on']);
        EligibilityRules::date($r['effective_on']);
        SapRules::text($r['reference'], 200);
        LedgerSchema::keys($r['qualifications'], self::FLAGS);
        foreach (self::FLAGS as $flag) {
            if ($r['qualifications'][$flag] !== true) {
                throw new InvalidArgumentException();
            }
        }
        self::basis($r['basis']);
        if ($r['effective_on'] > $r['on'] || $r['on'] !== $r['basis']['calculations']['reviewed_on']) {
            throw new InvalidArgumentException();
        }
    }

    public static function basis(#[\SensitiveParameter] array $b): void
    {
        LedgerSchema::keys($b, ['award', 'calculations', 'financial', 'peers']);
        FederalExchangeRules::position($b['award']);
        self::sources($b['calculations']);
        LedgerSchema::keys($b['financial'], ['items', 'basis_hash']);
        if (
            !is_string($b['financial']['basis_hash']) ||
            preg_match('/^[a-f0-9]{64}$/D', $b['financial']['basis_hash']) !== 1 ||
            !is_array($b['financial']['items']) || !array_is_list($b['financial']['items']) ||
            count($b['financial']['items']) > 63 || !is_array($b['peers']) || !array_is_list($b['peers']) ||
            count($b['peers']) > 63
        ) {
            throw new InvalidArgumentException();
        }
        foreach ($b['peers'] as $peer) {
            FederalExchangeRules::position($peer);
        }
        self::financialItems($b['financial']['items']);
    }

    public static function financialItems(#[\SensitiveParameter] array $items): void
    {
        if (!array_is_list($items) || count($items) > 63) {
            throw new InvalidArgumentException();
        }
        foreach ($items as $item) {
            LedgerSchema::keys($item, ['credit_id', 'source_id', 'disbursed_on', 'timezone',
                'period_starts_on', 'period_ends_on', 'gross_minor', 'reduced_minor', 'net_minor',
                'reporting_due_on', 'reductions']);
            new EntityId($item['credit_id']);
            new EntityId($item['source_id']);
            foreach (['disbursed_on', 'period_starts_on', 'period_ends_on', 'reporting_due_on'] as $date) {
                EligibilityRules::date($item[$date]);
            }
            new \DateTimeZone($item['timezone']);
            foreach (['gross_minor', 'reduced_minor', 'net_minor'] as $amount) {
                if (!is_int($item[$amount]) || $item[$amount] < 0 || $item[$amount] > 99999999) {
                    throw new InvalidArgumentException();
                }
            }
            if (
                !is_array($item['reductions']) || !array_is_list($item['reductions']) ||
                count($item['reductions']) > 4096
            ) {
                throw new InvalidArgumentException();
            }
            $seen = [];
            foreach ($item['reductions'] as $reduction) {
                LedgerSchema::keys($reduction, ['event_id', 'amount_minor', 'effective_on', 'posted_on', 'timezone']);
                new EntityId($reduction['event_id']);
                EligibilityRules::date($reduction['effective_on']);
                EligibilityRules::date($reduction['posted_on']);
                new \DateTimeZone($reduction['timezone']);
                if (
                    isset($seen[$reduction['event_id']]) || !is_int($reduction['amount_minor']) ||
                    $reduction['amount_minor'] < 1 || $reduction['amount_minor'] > $item['gross_minor']
                ) {
                    throw new InvalidArgumentException();
                }
                $seen[$reduction['event_id']] = true;
            }
        }
    }

    public static function transition(#[\SensitiveParameter] array $before, #[\SensitiveParameter] array $after): void
    {
        $r = $after['paid_revision'];
        self::revision($r);
        if (
            $before['financial_actions'] === [] || $before['cancelled'] || $r['on'] < $before['action_on'] ||
            $r['id'] === ($before['paid_revision']['id'] ?? null) ||
            $r['on'] !== $after['action_on'] || $r['supersedes_id'] !== ($before['paid_revision']['id'] ?? null) ||
            LedgerSchema::hash($before) !== $r['basis']['award']['source_hash'] ||
            $after['paid_allocation'] !== null ||
            array_diff_key($before, ['paid_revision' => true, 'paid_allocation' => true, 'action_on' => true]) !==
                array_diff_key($after, ['paid_revision' => true, 'paid_allocation' => true, 'action_on' => true]) ||
            LedgerSchema::hash($r['preview']) !== LedgerSchema::hash(
                \Domain\Aid\Service\PellPaidRevisionSources::preview(
                    $before,
                    $r['basis']['calculations'],
                    $r['basis']['financial']['items']
                )
            )
        ) {
            throw new InvalidArgumentException();
        }
    }

    public static function publicView(#[\SensitiveParameter] ?array $revision): ?array
    {
        return $revision === null ? null : array_intersect_key($revision, array_flip([
            'id', 'on', 'effective_on', 'preview']));
    }
}
