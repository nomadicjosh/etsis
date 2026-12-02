<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** A reasoned revised allocation precedes its independent money and federal clearance. */
final class PellPaidAllocationRules
{
    public const array FLAGS = ['calculation_qualified', 'external_inventory_qualified', 'sources_qualified',
        'allocation_qualified', 'financial_disposition_qualified', 'federal_followup_qualified', 'qualified'];
    public const array CHOICE = ['revision_id', 'effective_on', 'periods',
        'external', 'reference', ...self::FLAGS];
    public const array INPUT = ['context_id', 'source_token', ...self::CHOICE];
    public const array EXTERNAL = ['observed_on', 'annual_scope', 'lifetime_scope', 'annual_used_units',
        'lifetime_used_units', 'annual_limit_percent', 'year_round_qualified', 'rounding', 'reference'];

    public static function catalog(int $year): array
    {
        if ($year !== 2026) {
            throw new InvalidArgumentException(trans('No reviewed paid Pell allocation rules exist for this year.'));
        }
        return self::publication('fsa-2026-2027-revised-paid-allocation-2026-12-02');
    }

    private static function publication(string $edition): array
    {
        if ($edition !== 'fsa-2026-2027-revised-paid-allocation-2026-12-02') {
            throw new InvalidArgumentException();
        }
        $base = 'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/';
        return ['year' => 2026, 'edition' => $edition,
            'reviewed_on' => '2026-12-02', 'method' => 'revised_credit_term_allocation',
            'percent_scale' => 10000000, 'annual_limits' => [100, 150], 'lifetime_limit_percent' => 600,
            'rounding_method' => 'qualified_allocation_term_chain',
            'rounding_quanta' => ['cents' => 1, 'whole_dollars' => 100], 'references' => [
                $base . 'ch4-calculating-annual-awards-using-pell-grant-formulas',
                $base . 'ch6-transfer-students-and-remaining-eligibility',
                $base . 'ch7-initial-calculations-recalculations-and-overawards',
                $base . 'ch8-pell-grant-lifetime-eligibility-used-leu',
            ]];
    }

    private static function rules(array $rules, int $year, string $today): void
    {
        LedgerSchema::keys($rules, ['year', 'edition', 'reviewed_on', 'method', 'percent_scale', 'annual_limits',
            'lifetime_limit_percent', 'rounding_method', 'rounding_quanta', 'references']);
        if (
            $rules['year'] !== $year ||
            LedgerSchema::hash($rules) !== LedgerSchema::hash(self::publication($rules['edition'])) ||
            $rules['reviewed_on'] > $today
        ) {
            throw new InvalidArgumentException();
        }
    }

    public static function input(#[\SensitiveParameter] array $input): void
    {
        LedgerSchema::keys($input, self::INPUT);
        new EntityId($input['context_id']);
        SapRules::text($input['source_token'], 4096);
        self::validateChoice(array_intersect_key($input, array_flip(self::CHOICE)));
    }

    public static function choice(#[\SensitiveParameter] array $input): array
    {
        self::input($input);
        return array_intersect_key($input, array_flip(self::CHOICE));
    }

    private static function validateChoice(#[\SensitiveParameter] array $input): void
    {
        LedgerSchema::keys($input, self::CHOICE);
        new EntityId($input['revision_id']);
        EligibilityRules::date($input['effective_on']);
        SapRules::text($input['reference'], 200);
        foreach (self::FLAGS as $flag) {
            if ($input[$flag] !== true) {
                throw new InvalidArgumentException(trans(
                    'Qualify the complete revised allocation, actual external use ' .
                    'and remaining financial and federal work.'
                ));
            }
        }
        self::external($input['external']);
        self::periods($input['periods']);
    }

    private static function external(#[\SensitiveParameter] array $e): void
    {
        LedgerSchema::keys($e, self::EXTERNAL);
        EligibilityRules::date($e['observed_on']);
        SapRules::text($e['reference'], 200);
        if (
            $e['annual_scope'] !== 'other_schools_current_award_year' ||
            $e['lifetime_scope'] !== 'excluding_this_school_current_award_year' ||
            !is_int($e['annual_used_units']) || !is_int($e['lifetime_used_units']) ||
            !in_array($e['annual_limit_percent'], [100, 150], true) ||
            !is_bool($e['year_round_qualified']) ||
            $e['year_round_qualified'] !== ($e['annual_limit_percent'] === 150) ||
            $e['annual_used_units'] < 0 ||
            $e['annual_used_units'] > $e['annual_limit_percent'] * PellPaymentLimits::PERCENT_SCALE ||
            $e['lifetime_used_units'] < $e['annual_used_units'] ||
            $e['lifetime_used_units'] > 600 * PellPaymentLimits::PERCENT_SCALE ||
            !in_array($e['rounding'], ['cents', 'whole_dollars'], true)
        ) {
            throw new InvalidArgumentException(trans(
                'Use explicitly qualified annual and lifetime observations ' .
                'with this school’s current-year use excluded.'
            ));
        }
    }

    private static function periods(#[\SensitiveParameter] array $periods): void
    {
        if (!array_is_list($periods) || count($periods) < 1 || count($periods) > 6) {
            throw new InvalidArgumentException();
        }
        $seen = [];
        foreach ($periods as $p) {
            LedgerSchema::keys($p, ['case_id', 'amount_minor']);
            new EntityId($p['case_id']);
            if (
                isset($seen[$p['case_id']]) || !is_int($p['amount_minor']) ||
                $p['amount_minor'] < 0 || $p['amount_minor'] > 99999999
            ) {
                throw new InvalidArgumentException();
            }
            $seen[$p['case_id']] = true;
        }
    }

    /** Targets follow complete approved term choices; this method creates no historical payment observation. */
    public static function roundingTargets(
        #[\SensitiveParameter] array $calculations,
        #[\SensitiveParameter] array $choices,
        int $quantum
    ): array {
        PellPaidRevisionRules::sources($calculations);
        self::periods($choices);
        if (!in_array($quantum, [1, 100], true)) {
            throw new InvalidArgumentException();
        }
        $amounts = array_column($choices, 'amount_minor', 'case_id');
        $cases = $calculations['cases'];
        if (count($amounts) !== count($cases) || array_diff(array_keys($amounts), array_column($cases, 'id')) !== []) {
            throw new InvalidArgumentException();
        }
        usort($cases, static fn(array $a, array $b): int =>
            [$a['period']['starts_on'], $a['id']] <=> [$b['period']['starts_on'], $b['id']]);
        $chain = 0;
        $signature = null;
        $targets = [];
        foreach ($cases as $c) {
            $scheduled = BigRational::ofFraction(
                $c['scheduled']['scheduled_numerator'],
                $c['scheduled']['scheduled_denominator']
            );
            $term = BigRational::ofFraction($c['term']['term_numerator'], $c['term']['term_denominator']);
            $b = $c['rounding_basis'];
            $next = LedgerSchema::hash([$c['pursuit_id'], $c['program']['id'], $b['calendar'],
                $b['intensity_percent'], $b['term_divisor'], (string) $scheduled, (string) $term,
                $c['rules']['scheduled'], $c['rules']['term']]);
            if ($signature !== $next) {
                $chain = 0;
            }
            $before = $term->multipliedBy($chain)->dividedBy($quantum)->toScale(0, RoundingMode::HalfUp)->toInt();
            $after = $term->multipliedBy($chain + 1)->dividedBy($quantum)->toScale(0, RoundingMode::HalfUp)->toInt();
            $target = ($after - $before) * $quantum;
            if ($amounts[$c['id']] > $target || $amounts[$c['id']] % $quantum !== 0) {
                throw new InvalidArgumentException(
                    trans('Keep each allocation within the qualified cumulative rounding target.')
                );
            }
            $targets[$c['id']] = $target;
            $chain = $amounts[$c['id']] === $target ? $chain + 1 : 0;
            $signature = $next;
        }
        return $targets;
    }

    public static function calculate(
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] array $revision,
        #[\SensitiveParameter] array $basis,
        array $rules,
        string $today
    ): array {
        self::validateChoice($input);
        PellPaidRevisionRules::revision($revision);
        PellPaidRevisionRules::sources($basis['calculations']);
        PellPaidRevisionRules::financialItems($basis['financial']['items']);
        EligibilityRules::date($today);
        $calculations = $basis['calculations'];
        self::rules($rules, $calculations['year'], $today);
        if (
            $input['revision_id'] !== $revision['id'] || $input['effective_on'] > $today ||
            $input['effective_on'] < $revision['effective_on'] || $input['external']['observed_on'] !== $today ||
            LedgerSchema::hash(array_diff_key($calculations, ['reviewed_on' => true])) !==
                LedgerSchema::hash(array_diff_key($revision['basis']['calculations'], ['reviewed_on' => true]))
        ) {
            throw new InvalidArgumentException(
                trans('Review the actual current recorded revision and today’s external use.')
            );
        }
        $choices = array_column($input['periods'], 'amount_minor', 'case_id');
        $caseIds = array_column($calculations['cases'], 'id');
        if (count($choices) !== count($caseIds) || array_diff(array_keys($choices), $caseIds) !== []) {
            throw new InvalidArgumentException(trans('Make an explicit allocation choice for every revised period.'));
        }
        $used = BigRational::of(0);
        $rows = [];
        $quantum = $rules['rounding_quanta'][$input['external']['rounding']];
        $targets = self::roundingTargets($calculations, $input['periods'], $quantum);
        foreach ($calculations['cases'] as $c) {
            $amount = $choices[$c['id']];
            $scheduled = BigRational::ofFraction(
                $c['scheduled']['scheduled_numerator'],
                $c['scheduled']['scheduled_denominator']
            );
            if (!$scheduled->isZero()) {
                $used = $used->plus(BigRational::of($amount)->dividedBy($scheduled));
            }
            $items = array_values(array_filter(
                $basis['financial']['items'],
                static fn(array $i): bool => $i['source_id'] === $c['id']
            ));
            $gross = array_sum(array_column($items, 'gross_minor'));
            $reduced = array_sum(array_column($items, 'reduced_minor'));
            $net = array_sum(array_column($items, 'net_minor'));
            $rows[] = ['case_id' => $c['id'], 'program' => $c['program'], 'period' => $c['period'],
                'calculated_target_minor' => $c['term']['term_display_minor'],
                'rounding_target_minor' => $targets[$c['id']], 'approved_minor' => $amount,
                'gross_minor' => $gross, 'reduced_minor' => $reduced, 'net_minor' => $net,
                'excess_net_minor' => max(0, $net - $amount),
                'approved_above_net_minor' => max(0, $amount - $net)];
        }
        $scale = 100 * $rules['percent_scale'];
        $e = $input['external'];
        $annual = BigRational::ofFraction($e['annual_limit_percent'] * $rules['percent_scale'] -
            $e['annual_used_units'], $scale);
        $lifetime = BigRational::ofFraction($rules['lifetime_limit_percent'] * $rules['percent_scale'] -
            $e['lifetime_used_units'], $scale);
        if ($used->compareTo($annual) > 0 || $used->compareTo($lifetime) > 0) {
            throw new InvalidArgumentException(trans(
                'The complete revised allocation exceeds the qualified remaining annual or lifetime eligibility.'
            ));
        }
        usort($rows, static fn(array $a, array $b): int =>
            [$a['period']['starts_on'], $a['case_id']] <=> [$b['period']['starts_on'], $b['case_id']]);
        return ['approved_minor' => array_sum(array_column($rows, 'approved_minor')),
            'calculated_target_minor' => array_sum(array_column($rows, 'calculated_target_minor')),
            'rounding_target_minor' => array_sum(array_column($rows, 'rounding_target_minor')),
            'gross_minor' => array_sum(array_column($rows, 'gross_minor')),
            'reduced_minor' => array_sum(array_column($rows, 'reduced_minor')),
            'net_minor' => array_sum(array_column($rows, 'net_minor')),
            'excess_net_minor' => array_sum(array_column($rows, 'excess_net_minor')),
            'approved_above_net_minor' => array_sum(array_column($rows, 'approved_above_net_minor')),
            'allocation_fraction_numerator' => (string) $used->getNumerator(),
            'allocation_fraction_denominator' => (string) $used->getDenominator(),
            'annual_remaining_numerator' => (string) $annual->getNumerator(),
            'annual_remaining_denominator' => (string) $annual->getDenominator(),
            'lifetime_remaining_numerator' => (string) $lifetime->getNumerator(),
            'lifetime_remaining_denominator' => (string) $lifetime->getDenominator(),
            'quantum_minor' => $quantum, 'periods' => $rows];
    }

    public static function allocation(#[\SensitiveParameter] array $a): void
    {
        LedgerSchema::keys($a, ['id', 'on', 'supersedes_id', 'choice', 'basis', 'rules', 'preview']);
        new EntityId($a['id']);
        EligibilityRules::date($a['on']);
        if ($a['supersedes_id'] !== null) {
            new EntityId($a['supersedes_id']);
        }
        self::validateChoice($a['choice']);
        PellPaidRevisionRules::basis($a['basis']);
        self::rules($a['rules'], $a['basis']['calculations']['year'], $a['on']);
        if (
            $a['on'] !== $a['basis']['calculations']['reviewed_on'] ||
            $a['choice']['effective_on'] > $a['on'] || $a['choice']['external']['observed_on'] !== $a['on']
        ) {
            throw new InvalidArgumentException();
        }
    }

    public static function transition(#[\SensitiveParameter] array $before, #[\SensitiveParameter] array $after): void
    {
        $a = $after['paid_allocation'];
        self::allocation($a);
        $revision = $before['paid_revision'] ?? throw new InvalidArgumentException();
        if (
            $before['cancelled'] || $before['financial_actions'] === [] ||
            $a['supersedes_id'] !== ($before['paid_allocation']['id'] ?? null) ||
            $a['id'] === ($before['paid_allocation']['id'] ?? null) ||
            $a['on'] < $before['action_on'] || $a['on'] !== $after['action_on'] ||
            $a['basis']['award']['source_hash'] !== LedgerSchema::hash($before) ||
            array_diff_key($before, ['paid_allocation' => true, 'action_on' => true]) !==
                array_diff_key($after, ['paid_allocation' => true, 'action_on' => true]) ||
            LedgerSchema::hash($a['preview']) !== LedgerSchema::hash(
                self::calculate($a['choice'], $revision, $a['basis'], $a['rules'], $a['on'])
            )
        ) {
            throw new InvalidArgumentException();
        }
        \Domain\Aid\Service\PellPaidRevisionSources::preview(
            $before,
            $a['basis']['calculations'],
            $a['basis']['financial']['items']
        );
    }

    public static function publicView(#[\SensitiveParameter] ?array $allocation): ?array
    {
        if ($allocation === null) {
            return null;
        }
        return ['id' => $allocation['id'], 'on' => $allocation['on'],
            'effective_on' => $allocation['choice']['effective_on'],
            'revision_id' => $allocation['choice']['revision_id'],
            'preview' => self::publicPreview($allocation['preview'])];
    }

    public static function publicPreview(#[\SensitiveParameter] array $preview): array
    {
        return array_intersect_key($preview, array_flip([
            'approved_minor', 'calculated_target_minor', 'rounding_target_minor', 'gross_minor',
            'reduced_minor', 'net_minor', 'excess_net_minor', 'approved_above_net_minor', 'quantum_minor', 'periods']));
    }
}
