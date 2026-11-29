<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** A documented single-term, non-Pell need review; no award or eligibility determination. */
final class TermNeed
{
    public const array PROGRAMS = ['fseog', 'fws', 'direct_subsidized'];

    public static function assistance(array $items): int
    {
        if (!array_is_list($items) || count($items) > 40) {
            throw new \InvalidArgumentException(trans('Review at most forty applicable assistance entries.'));
        }
        $total = 0;
        foreach ($items as $item) {
            LedgerSchema::keys($item, ['label', 'minor']);
            AttendanceCosts::text($item['label'], 120);
            if (!is_int($item['minor']) || $item['minor'] < 0 || $item['minor'] > 99999999) {
                throw new \InvalidArgumentException(trans('Use a bounded non-negative USD assistance amount.'));
            }
            $total += $item['minor'];
        }
        if ($total > 999999999) {
            throw new \InvalidArgumentException(trans('The assistance total exceeds the review limit.'));
        }
        return $total;
    }

    public static function calculate(array $costs, int $sai, array $assistance): array
    {
        if ($sai < -1500 || $sai > 999999) {
            throw new \InvalidArgumentException();
        }
        $coa = AttendanceCosts::total($costs);
        $ofa = self::assistance($assistance);
        $effective = max(0, $sai) * 100;
        return ['coa_minor' => $coa, 'sai_minor' => $sai * 100, 'effective_sai_minor' => $effective,
            'assistance_minor' => $ofa, 'need_before_assistance_minor' => max(0, $coa - $effective),
            'remaining_need_minor' => max(0, $coa - $effective - $ofa),
            'remaining_coa_minor' => max(0, $coa - $ofa), 'assistance_above_cost_minor' => max(0, $ofa - $coa)];
    }

    public static function validate(array $n, array $budget): void
    {
        LedgerSchema::keys($n, ['pursuit_id', 'program', 'funding_program', 'source', 'assistance',
            'coa_reference', 'assistance_reference', 'qualified', 'reviewed_on', 'result']);
        new EntityId($n['pursuit_id']);
        LedgerSchema::keys($n['program'], ['id', 'code', 'title']);
        new EntityId($n['program']['id']);
        AttendanceCosts::text($n['program']['code'], 80);
        AttendanceCosts::text($n['program']['title'], 255);
        foreach (['coa_reference', 'assistance_reference'] as $key) {
            AttendanceCosts::text($n[$key], 100);
        }
        SapOutcomeRules::date($n['reviewed_on']);
        $s = $n['source'];
        LedgerSchema::keys($s, ['id', 'version', 'event_id', 'year', 'number', 'sai', 'person_id', 'coordination']);
        foreach (['id', 'event_id', 'person_id'] as $key) {
            new EntityId($s[$key]);
        }
        IsirCoordinationSnapshot::schema($s['coordination']);
        if (
            $budget['kind'] !== 'student' || $budget['currency'] !== 'USD' || $n['qualified'] !== true ||
            $budget['term']['starts_on'] < $budget['year'] . '-07-01' ||
            $budget['term']['ends_on'] > ($budget['year'] + 1) . '-06-30' ||
            !in_array($n['funding_program'], self::PROGRAMS, true) || !is_int($s['year']) ||
            $s['year'] !== $budget['year'] || $s['person_id'] !== $budget['person_id'] ||
            $s['coordination']['target_id'] !== $s['id'] || $s['coordination']['person_id'] !== $s['person_id'] ||
            !is_int($s['version']) || $s['version'] < 1 || $s['version'] > 300 ||
            !is_int($s['number']) || $s['number'] < 1 || $s['number'] > 99 || !is_int($s['sai']) ||
            LedgerSchema::hash($n['result']) !== LedgerSchema::hash(self::calculate(
                $budget['costs'],
                $s['sai'],
                $n['assistance']
            ))
        ) {
            throw new \InvalidArgumentException(trans(
                'Retain the actual USD term, reviewed ISIR and complete need review.'
            ));
        }
    }

    public static function visible(array $n): array
    {
        $visible = array_intersect_key($n, array_flip(['program', 'funding_program', 'reviewed_on', 'result']));
        unset($visible['result']['sai_minor'], $visible['result']['effective_sai_minor']);
        return $visible;
    }
}
