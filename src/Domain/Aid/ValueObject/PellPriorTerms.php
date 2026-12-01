<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Brick\Math\BigRational;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Minimized references to genuine earlier term decisions and separately observed net payments. */
final class PellPriorTerms
{
    public const string SCOPE = 'reviewed_formula_one_terms';

    public static function basis(array $pell): array
    {
        $scheduled = $pell['scheduled_review'];
        $term = $pell['term_review'];
        return ['calendar' => $pell['cost_review']['calendar'],
            'scheduled_numerator' => $scheduled['result']['scheduled_numerator'],
            'scheduled_denominator' => $scheduled['result']['scheduled_denominator'],
            'scheduled_edition' => $scheduled['rules']['edition'],
            'intensity_percent' => $term['result']['intensity_percent'],
            'term_divisor' => $term['result']['term_divisor'],
            'term_numerator' => $term['result']['term_numerator'],
            'term_denominator' => $term['result']['term_denominator'],
            'term_edition' => $term['rules']['edition']];
    }

    public static function snapshot(array $item, int $paid, string $reference): array
    {
        $d = $item['definition'];
        $pell = $d['pell_review'];
        if (
            $d['voided'] || $d['outcome'] !== 'clear' || ($pell['outcome'] ?? null) !== 'clear' ||
            ($pell['term_review'] ?? null) === null || ($pell['scheduled_review'] ?? null) === null
        ) {
            throw new \InvalidArgumentException(trans('Choose a clear prior review with a qualified Pell term basis.'));
        }
        $term = $pell['term_review'];
        $amount = $pell['scheduled_review']['result'];
        if (
            BigRational::ofFraction($amount['scheduled_numerator'], $amount['scheduled_denominator'])
            ->compareTo(0) <= 0
        ) {
            throw new \InvalidArgumentException(trans(
                'A zero-award prior term requires separate payment reconciliation before it can be linked.'
            ));
        }
        return ['id' => $item['id'], 'version' => $item['version'], 'event_id' => $item['event_id'],
            'source_hash' => LedgerSchema::hash($d), 'period' => $d['period'],
            'term_role' => $term['term_role'], ...self::basis($pell),
            'paid_minor' => $paid, 'reference' => $reference];
    }

    public static function requests(array $sources): array
    {
        return array_map(static fn(array $source): array => array_intersect_key(
            $source,
            array_flip(['id', 'version', 'paid_minor', 'reference'])
        ), $sources);
    }

    public static function amount(array $source, string $prefix): BigRational
    {
        foreach (['numerator', 'denominator'] as $part) {
            $value = $source[$prefix . '_' . $part];
            if (!is_string($value) || preg_match('/^[1-9][0-9]{0,29}$/D', $value) !== 1) {
                throw new \InvalidArgumentException();
            }
        }
        return BigRational::ofFraction($source[$prefix . '_numerator'], $source[$prefix . '_denominator']);
    }

    public static function validate(array $sources, array $general): void
    {
        if (!array_is_list($sources) || count($sources) > 2) {
            throw new \InvalidArgumentException();
        }
        $calendar = $general['pell_review']['cost_review']['calendar'];
        $currentRole = $general['pell_review']['term_review']['term_role'];
        $roles = $calendar === 'semester' ? ['fall', 'spring'] : ['fall', 'winter', 'spring'];
        $ids = $periods = $seenRoles = [];
        $lastEnd = '';
        $lastRole = -1;
        foreach ($sources as $source) {
            LedgerSchema::keys($source, [
                'id', 'version', 'event_id', 'source_hash', 'period', 'calendar', 'term_role',
                'scheduled_numerator', 'scheduled_denominator', 'scheduled_edition', 'intensity_percent',
                'term_divisor', 'term_numerator', 'term_denominator', 'term_edition', 'paid_minor', 'reference',
            ]);
            foreach (['id', 'event_id'] as $key) {
                new EntityId($source[$key]);
            }
            $period = $source['period'];
            LedgerSchema::keys($period, ['id', 'code', 'starts_on', 'ends_on']);
            new EntityId($period['id']);
            AttendanceCosts::text($period['code'], 191);
            foreach (['starts_on', 'ends_on'] as $key) {
                EligibilityRules::date($period[$key]);
            }
            foreach (['scheduled_edition', 'term_edition'] as $key) {
                AttendanceCosts::text($source[$key], 100);
            }
            AttendanceCosts::text($source['reference'], 200);
            if (
                !is_int($source['version']) || $source['version'] < 1 || $source['version'] > 64 ||
                !is_string($source['source_hash']) || preg_match('/^[a-f0-9]{64}$/D', $source['source_hash']) !== 1 ||
                !is_int($source['paid_minor']) || $source['paid_minor'] < 0 || $source['paid_minor'] > 99999999 ||
                !is_int($source['intensity_percent']) || $source['intensity_percent'] < 50 ||
                $source['intensity_percent'] > 100 || $source['calendar'] !== $calendar ||
                $source['term_divisor'] !== ($calendar === 'semester' ? 2 : 3) ||
                !in_array($source['term_role'], $roles, true) ||
                array_search($source['term_role'], $roles, true) >= array_search($currentRole, $roles, true) ||
                array_search($source['term_role'], $roles, true) <= $lastRole ||
                isset($ids[$source['id']]) || isset($periods[$period['id']]) ||
                isset($seenRoles[$source['term_role']]) ||
                $period['id'] === $general['period']['id'] ||
                $period['starts_on'] <= $lastEnd || $period['starts_on'] > $period['ends_on'] ||
                $period['starts_on'] < $general['year'] . '-07-01' ||
                $period['ends_on'] >= $general['period']['starts_on']
            ) {
                throw new \InvalidArgumentException(trans(
                    'Choose distinct, earlier, nonoverlapping reviews for this program, calendar and award year.'
                ));
            }
            $expected = self::amount($source, 'scheduled')->multipliedBy($source['intensity_percent'])
                ->dividedBy(100)->dividedBy($source['term_divisor']);
            if ($expected->compareTo(self::amount($source, 'term')) !== 0) {
                throw new \InvalidArgumentException();
            }
            $ids[$source['id']] = $periods[$period['id']] = $seenRoles[$source['term_role']] = true;
            $lastEnd = $period['ends_on'];
            $lastRole = array_search($source['term_role'], $roles, true);
        }
    }
}
