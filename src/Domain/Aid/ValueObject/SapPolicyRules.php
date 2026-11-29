<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Genuine program schedules and credit-based standards; absent earlier settings remain absent. */
final class SapPolicyRules
{
    public static function scheduleId(EntityId $program): EntityId
    {
        return DerivedIdentity::from($program, 'sis.sap_policy_schedule');
    }

    public static function schedule(array $d): void
    {
        LedgerSchema::keys($d, ['kind', 'name', 'program', 'active', 'entries']);
        LedgerSchema::keys($d['program'], ['id', 'code', 'title']);
        new EntityId($d['program']['id']);
        SapRules::text($d['program']['code'], 80);
        SapRules::text($d['program']['title'], 255);
        SapRules::text($d['name'], 120);
        if (
            $d['kind'] !== 'schedule' || !is_bool($d['active']) || !array_is_list($d['entries']) ||
            count($d['entries']) < 1 || count($d['entries']) > 20
        ) {
            throw new \InvalidArgumentException(trans('Publish one to twenty ordered SAP schedule periods.'));
        }
        $previous = null;
        foreach ($d['entries'] as $index => $entry) {
            LedgerSchema::keys($entry, ['from', 'through', 'policy', 'policy_name',
                ...(array_key_exists('categories', $entry) ? ['categories'] : [])]);
            if (array_key_exists('categories', $entry)) {
                SapApplicabilityRules::categories($entry['categories']);
            }
            SapRules::text($entry['policy_name'], 120);
            SapOutcomeRules::date($entry['from']);
            if ($entry['through'] !== null) {
                SapOutcomeRules::date($entry['through']);
            }
            if (
                ($entry['through'] !== null && $entry['through'] < $entry['from']) ||
                ($index > 0 && $entry['from'] < $previous)
            ) {
                throw new \InvalidArgumentException(trans(
                    'Order SAP schedule periods by start date; overlapping dates require disjoint categories.'
                ));
            }
            self::reference($entry['policy']);
            foreach (array_slice($d['entries'], 0, $index) as $earlier) {
                if (
                    ($earlier['through'] === null || $entry['from'] <= $earlier['through']) &&
                    SapApplicabilityRules::intersect($entry, $earlier)
                ) {
                    throw new \InvalidArgumentException(trans(
                        'Overlapping SAP periods must target different catalog cohorts or load classifications.'
                    ));
                }
            }
            $previous = $entry['from'];
        }
    }

    public static function reference(array $p): void
    {
        LedgerSchema::keys($p, ['id', 'version', 'event_id']);
        new EntityId($p['id']);
        new EntityId($p['event_id']);
        if (!is_int($p['version']) || $p['version'] < 1 || $p['version'] > 64) {
            throw new \InvalidArgumentException();
        }
    }

    public static function entry(array $d, string $periodEnd, ?array $context = null): ?array
    {
        self::schedule($d);
        SapOutcomeRules::date($periodEnd);
        foreach ($d['entries'] as $entry) {
            if ($periodEnd >= $entry['from'] && ($entry['through'] === null || $periodEnd <= $entry['through'])) {
                foreach (['cohort' => 'cohort_year_id', 'load_code' => 'load_code'] as $key => $field) {
                    $expected = $key === 'cohort' ? ($entry['categories'][$key]['id'] ?? null) :
                    ($entry['categories'][$key] ?? null);
                    if ($expected === null) {
                        continue;
                    }
                    if (($context[$field] ?? null) === null) {
                        throw new \InvalidArgumentException(trans(
                            'Verify the catalog cohort and recorded load required by the SAP schedule.'
                        ));
                    }
                    if ($context[$field] !== $expected) {
                        continue 2;
                    }
                }
                return $entry;
            }
        }
        return null;
    }

    public static function progression(array $p): void
    {
        LedgerSchema::keys($p, ['basis', 'bands']);
        if (
            !in_array($p['basis'], ['attempted_milli', 'completed_milli'], true) ||
            !array_is_list($p['bands']) || count($p['bands']) < 1 || count($p['bands']) > 20
        ) {
            throw new \InvalidArgumentException(trans(
                'Choose a credit basis and one to twenty SAP progression bands.'
            ));
        }
        $previous = 0;
        foreach ($p['bands'] as $band) {
            LedgerSchema::keys($band, ['from_milli', 'minimum_gpa_milli', 'pace_numerator', 'pace_denominator']);
            if (
                !is_int($band['from_milli']) || $band['from_milli'] <= $previous || $band['from_milli'] > 10000000 ||
                !is_int($band['minimum_gpa_milli']) || $band['minimum_gpa_milli'] < 0 ||
                $band['minimum_gpa_milli'] > 10000 ||
                !is_int($band['pace_numerator']) || !is_int($band['pace_denominator']) ||
                $band['pace_numerator'] < 1 || $band['pace_denominator'] > 1000 ||
                $band['pace_numerator'] > $band['pace_denominator']
            ) {
                throw new \InvalidArgumentException(trans(
                    'Use increasing positive credit boundaries, valid GPA and exact pace ratios.'
                ));
            }
            $previous = $band['from_milli'];
        }
    }

    public static function standards(array $policy, #[\SensitiveParameter] array $measures): array
    {
        $result = ['from_milli' => 0, 'until_milli' => null,
            ...array_intersect_key($policy, array_flip(['minimum_gpa_milli', 'pace_numerator', 'pace_denominator']))];
        if (!isset($policy['progression'])) {
            return $result;
        }
        $p = $policy['progression'];
        self::progression($p);
        $result['basis'] = $p['basis'];
        $result['credits_milli'] = $measures[$p['basis']];
        foreach ($p['bands'] as $band) {
            if ($band['from_milli'] > $result['credits_milli']) {
                $result['until_milli'] = $band['from_milli'];
                break;
            }
            $result = array_replace($result, $band);
        }
        return $result;
    }

    public static function selection(array $selection, #[\SensitiveParameter] array $assessment): void
    {
        LedgerSchema::keys($selection, ['schedule', 'checked_on',
            ...(array_key_exists('applicability', $selection) ? ['applicability'] : [])]);
        SapOutcomeRules::date($selection['checked_on']);
        if (array_key_exists('applicability', $selection)) {
            SapApplicabilityRules::snapshot($selection['applicability'], $assessment, $selection['checked_on']);
        }
        $s = $selection['schedule'];
        LedgerSchema::keys($s, ['id', 'version', 'event_id', 'definition']);
        self::reference(array_intersect_key($s, array_flip(['id', 'version', 'event_id'])));
        self::schedule($s['definition']);
        $entry = self::entry(
            $s['definition'],
            $assessment['term']['ends_on'],
            SapApplicabilityRules::context($selection['applicability'] ?? null)
        );
        $reference = array_intersect_key($assessment['policy'], array_flip(['id', 'version', 'event_id']));
        if (
            !$s['definition']['active'] || $s['definition']['program']['id'] !== $assessment['program']['id'] ||
            $s['id'] !== self::scheduleId(new EntityId($assessment['program']['id']))->value ||
            $entry === null || LedgerSchema::hash($entry['policy']) !== LedgerSchema::hash($reference) ||
            $selection['checked_on'] < $assessment['term']['ends_on']
        ) {
            throw new \InvalidArgumentException(trans(
                'Retain the actual program schedule and applicable SAP publication.'
            ));
        }
    }
}
