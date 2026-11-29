<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Genuine appeal/plan facts in the existing SAP case. Absent earlier state remains absent. */
final class SapAppealRules
{
    public const array TYPES = [
        'appeal_submitted', 'appeal_withdrawn', 'appeal_decided', 'plan_agreed', 'appeal_voided', 'plan_reviewed',
    ];
    public const array OWNER_TYPES = ['appeal_submitted', 'appeal_withdrawn', 'plan_agreed'];

    public static function policy(array $a): void
    {
        LedgerSchema::keys($a, ['enabled', 'allow_plans', 'deadline_days']);
        if (
            !is_bool($a['enabled']) || !is_bool($a['allow_plans']) ||
            ($a['deadline_days'] !== null && (
                !is_int($a['deadline_days']) || $a['deadline_days'] < 1 || $a['deadline_days'] > 365
            ))
        ) {
            throw new \InvalidArgumentException(trans(
                'Choose valid published appeal options and an optional 1–365 day deadline.'
            ));
        }
    }

    public static function validate(array $d): void
    {
        $extra = match ($d['kind'] ?? null) {
            'appeal_submitted' => ['notice_id', 'owner_id', 'purpose', 'why_failed', 'what_changed'],
            'appeal_withdrawn' => ['notice_id', 'owner_id', 'result_notice_id'],
            'appeal_decided' => [
                'result_notice_id', 'approved', 'recovery', 'feasible', 'reference', 'message', 'plan',
            ],
            'plan_agreed' => ['notice_id', 'owner_id', 'result_notice_id', 'accept'],
            'appeal_voided' => ['result_notice_id', 'message'],
            'plan_reviewed' => ['plan_version', 'decision', 'conditions_met', 'reference', 'message', 'complete'],
            default => throw new \InvalidArgumentException(),
        };
        LedgerSchema::keys($d, ['kind', 'appeal_id', 'occurred_on', ...$extra]);
        new EntityId($d['appeal_id']);
        SapOutcomeRules::date($d['occurred_on']);
        foreach (['owner_id', 'notice_id', 'result_notice_id'] as $key) {
            if (isset($d[$key])) {
                new EntityId($d[$key]);
            }
        }
        if (isset($d['message'])) {
            SapRules::text($d['message'], 2000, multiline: true);
        }
        if (isset($d['reference'])) {
            SapRules::text($d['reference'], 100);
        }
        if ($d['kind'] === 'appeal_submitted') {
            if (!in_array($d['purpose'], ['reconsideration', 'plan_change'], true)) {
                throw new \InvalidArgumentException();
            }
            SapRules::text($d['why_failed'], 2000, multiline: true);
            SapRules::text($d['what_changed'], 2000, multiline: true);
        } elseif ($d['kind'] === 'appeal_decided') {
            if (!is_bool($d['approved']) || !is_bool($d['feasible'])) {
                throw new \InvalidArgumentException();
            }
            if (!$d['approved']) {
                if ($d['feasible'] || $d['recovery'] !== null || $d['plan'] !== null) {
                    throw new \InvalidArgumentException();
                }
            } else {
                if (!$d['feasible'] || !in_array($d['recovery'], ['one_period', 'academic_plan'], true)) {
                    throw new \InvalidArgumentException(trans(
                        'Approve only a documented feasible recovery or finite academic plan.'
                    ));
                }
                if ($d['recovery'] === 'academic_plan') {
                    LedgerSchema::keys($d['plan'], ['terms', 'finish_on', 'finish_kind']);
                    SapRules::text($d['plan']['terms'], 2000, multiline: true);
                    SapOutcomeRules::date($d['plan']['finish_on']);
                    if (!in_array($d['plan']['finish_kind'], ['standards', 'program_completion'], true)) {
                        throw new \InvalidArgumentException();
                    }
                } elseif ($d['plan'] !== null) {
                    throw new \InvalidArgumentException();
                }
            }
        } elseif ($d['kind'] === 'plan_agreed') {
            if (!is_bool($d['accept'])) {
                throw new \InvalidArgumentException();
            }
        } elseif ($d['kind'] === 'plan_reviewed') {
            if (
                !is_int($d['plan_version']) || $d['plan_version'] < 1 || $d['plan_version'] > 128 ||
                !is_bool($d['conditions_met']) || !is_bool($d['complete']) ||
                $d['decision']['decided_on'] !== $d['occurred_on']
            ) {
                throw new \InvalidArgumentException();
            }
            SapOutcomeRules::validate($d['decision'], $d['complete']);
        }
    }

    public static function active(?array $plan): bool
    {
        return ($plan['status'] ?? null) === 'active';
    }

    public static function planReference(array $plan): array
    {
        return array_intersect_key($plan, array_flip([
            'id', 'accepted_version', 'terms', 'finish_on', 'finish_kind', 'probation_period', 'unit', 'appeal_policy',
        ]));
    }

    public static function blockOrdinary(array $state, array $decision): void
    {
        $a = $state['appeal'] ?? null;
        $same = $state['decision']['assessment']['definition']['term']['id'] ===
        $decision['assessment']['definition']['term']['id'];
        if (
            in_array($a['status'] ?? null, ['pending', 'offered'], true) || self::active($state['plan'] ?? null) ||
            ($same && ($a['status'] ?? null) === 'approved')
        ) {
            throw new \InvalidArgumentException(trans(
                'Resolve the current appeal or review the agreed academic plan before replacing ' .
                'this outcome.'
            ));
        }
    }

    private static function notice(array $state, array $d, int $version, string $outcome, string $message): array
    {
        $state['decision']['outcome'] = $outcome;
        $state['decision']['notice_id'] = $d['result_notice_id'];
        $state['decision']['decided_on'] = $d['occurred_on'];
        $state['decision_version'] = $version;
        $policy = $state['decision']['assessment']['definition']['policy']['definition'];
        $instructions = $policy['outcomes']['student_instructions'];
        $state['notice_message'] = $message === $instructions ? $message : $message . "\n\n" . $instructions;
        $state['deliveries'] = [];
        $state['acknowledgments'] = [];
        return $state;
    }

    public static function apply(array $state, array $d, int $version): array
    {
        self::validate($d);
        $base = $state['decision'];
        $policy = $base['assessment']['definition']['policy']['definition'];
        $settings = self::active($state['plan'] ?? null)
        ? $state['plan']['appeal_policy'] : ($policy['outcomes']['appeals'] ?? null);
        if ($state['voided'] || $d['occurred_on'] < $base['decided_on']) {
            throw new \InvalidArgumentException();
        }
        $current = $state['appeal'] ?? null;
        $plan = $state['plan'] ?? null;
        if ($d['kind'] === 'appeal_submitted') {
            if (
                $settings === null || !$settings['enabled'] || $d['notice_id'] !== $base['notice_id'] ||
                in_array($current['status'] ?? null, ['pending', 'offered'], true)
            ) {
                throw new \InvalidArgumentException(trans(
                    'Use the current appeal-enabled notice and resolve any pending request first.'
                ));
            }
            $amendment = $d['purpose'] === 'plan_change';
            if ($amendment ? !self::active($plan) : ($base['outcome'] !== 'ineligible' || self::active($plan))) {
                throw new \InvalidArgumentException();
            }
            if (
                $d['occurred_on'] > $base['period']['ends_on'] ||
                ($settings['deadline_days'] !== null &&
                    $d['occurred_on'] > (new \DateTimeImmutable($base['decided_on']))
                    ->modify('+' . $settings['deadline_days'] . ' days')->format('Y-m-d'))
            ) {
                throw new \InvalidArgumentException(trans(
                    'The published appeal window or covered payment period has ended.'
                ));
            }
            $state['appeal'] = [
                'id' => $d['appeal_id'],
                'status' => 'pending',
                'request' => $d,
                'assessment' => $base['assessment'],
                'period' => $base['period'],
                'previous_plan' => $amendment ? $plan : null,
            ];
            return $state;
        }
        if ($d['kind'] === 'plan_reviewed') {
            if (
                !self::active($plan) || $plan['id'] !== $d['appeal_id'] ||
                $plan['accepted_version'] !== $d['plan_version'] ||
                in_array($current['status'] ?? null, ['pending', 'offered'], true)
            ) {
                throw new \InvalidArgumentException(trans(
                    'Review only the agreed active plan after resolving pending amendments.'
                ));
            }
            $source = $d['decision']['assessment']['definition'];
            if (
                $source['term']['id'] !== $base['period']['id'] ||
                $source['policy']['definition']['unit'] !== $plan['unit']
            ) {
                throw new \InvalidArgumentException();
            }
            $met = $source['result']['status'] === 'standards_met';
            $completed = $d['conditions_met'] && $source['measures']['remaining_milli'] === 0 &&
            $source['term']['ends_on'] <= $plan['finish_on'] && ($met || $plan['finish_kind'] === 'program_completion');
            if ($d['complete'] && !$completed) {
                throw new \InvalidArgumentException(trans(
                    'Close a plan only after a documented successful completion review.'
                ));
            }
            $next = SapOutcomeRules::decisionState($state, $d['decision'], $version, true, $d['complete']);
            if ($d['complete']) {
                $outcome = 'plan_completed';
                $plan['status'] = 'completed';
            } elseif ($met) {
                $outcome = 'satisfactory';
                $plan['status'] = 'completed';
            } elseif (
                $d['conditions_met'] && $source['term']['ends_on'] < $plan['finish_on'] &&
                $d['decision']['period']['ends_on'] <= $plan['finish_on']
            ) {
                $outcome = 'plan';
            } else {
                $outcome = 'ineligible';
                $plan['status'] = 'failed';
            }
            $next['plan'] = $plan;
            $next['appeal'] = $current;
            if ($current['id'] === $plan['id']) {
                $next['appeal']['status'] = $plan['status'] === 'active' ? 'approved' : $plan['status'];
            }
            $next['decision']['outcome'] = $outcome;
            $next['notice_message'] = $d['message'] . "\n\n" .
            $source['policy']['definition']['outcomes']['student_instructions'];
            return $next;
        }
        if (
            $d['kind'] === 'appeal_voided' && self::active($plan) && $plan['id'] === $d['appeal_id'] &&
            ($current['id'] ?? null) !== $d['appeal_id']
        ) {
            $state['plan']['status'] = 'voided';
            return self::notice(
                $state,
                $d,
                $version,
                $base['outcome'] === 'satisfactory' ? 'satisfactory' : 'ineligible',
                $d['message']
            );
        }
        if (
            $current === null ||
            $current['id'] !== $d['appeal_id'] ||
            $d['occurred_on'] < $current['request']['occurred_on']
        ) {
            throw new \InvalidArgumentException();
        }
        $amendment = $current['request']['purpose'] === 'plan_change';
        $instructions = $policy['outcomes']['student_instructions'];
        if ($d['kind'] === 'appeal_voided') {
            if ($current['status'] === 'voided') {
                throw new \InvalidArgumentException();
            }
            $state['appeal']['status'] = 'voided';
            $outcome = $base['outcome'];
            if (($plan['id'] ?? null) === $current['id']) {
                $previous = $current['previous_plan'];
                if (self::active($previous) && $previous['finish_on'] >= $base['period']['ends_on']) {
                    $state['plan'] = $previous;
                } else {
                    $state['plan']['status'] = 'voided';
                    if ($outcome !== 'satisfactory') {
                        $outcome = 'ineligible';
                    }
                }
            } elseif (!$amendment && $outcome !== 'satisfactory') {
                $outcome = 'ineligible';
            }
            return self::notice($state, $d, $version, $outcome, $d['message']);
        }
        if ($d['kind'] === 'appeal_withdrawn') {
            if (
                $current['status'] !== 'pending' ||
                $current['request']['owner_id'] !== $d['owner_id'] ||
                $d['notice_id'] !== $base['notice_id']
            ) {
                throw new \InvalidArgumentException();
            }
            $state['appeal']['status'] = 'withdrawn';
            return self::notice($state, $d, $version, $base['outcome'], $instructions);
        }
        if (
            ($d['kind'] === 'appeal_decided' || ($d['kind'] === 'plan_agreed' && $d['accept'])) &&
            ($d['occurred_on'] > $base['period']['ends_on'] ||
            LedgerSchema::hash($current['assessment']) !== LedgerSchema::hash($base['assessment']))
        ) {
            throw new \InvalidArgumentException(trans(
                'Review the current assessment within the covered period before deciding this ' .
                'appeal.'
            ));
        }
        if ($d['kind'] === 'appeal_decided') {
            if ($current['status'] !== 'pending') {
                throw new \InvalidArgumentException();
            }
            $state['appeal']['review'] = $d;
            if (!$d['approved']) {
                $state['appeal']['status'] = 'denied';
                return self::notice($state, $d, $version, $base['outcome'], $d['message']);
            }
            if ($d['recovery'] === 'one_period') {
                if ($amendment || !$base['assessment']['definition']['result']['timeframe_met']) {
                    throw new \InvalidArgumentException(trans(
                        'Use a feasible academic plan for this appeal rather than a one-period recovery ' .
                        'decision.'
                    ));
                }
                $state['appeal']['status'] = 'approved';
                return self::notice($state, $d, $version, 'probation', $d['message']);
            }
            if (!$settings['allow_plans'] || $d['plan']['finish_on'] < $base['period']['ends_on']) {
                throw new \InvalidArgumentException(trans(
                    'Use an enabled finite plan that covers the initial payment period.'
                ));
            }
            $state['appeal']['status'] = 'offered';
            $state['appeal']['offer'] = $d;
            return self::notice(
                $state,
                $d,
                $version,
                $amendment ? $base['outcome'] : 'plan_pending',
                $d['message'] . "\n\n" . $d['plan']['terms']
            );
        }
        if (
            $current['status'] !== 'offered' ||
            $current['request']['owner_id'] !== $d['owner_id'] ||
            $d['notice_id'] !== $base['notice_id']
        ) {
            throw new \InvalidArgumentException();
        }
        $offer = $current['offer'];
        if (!$d['accept']) {
            $state['appeal']['status'] = 'declined';
            return self::notice($state, $d, $version, $amendment ? $base['outcome'] : 'ineligible', $instructions);
        }
        $state['plan'] = $offer['plan'] + [
            'id' => $current['id'],
            'accepted_version' => $version,
            'status' => 'active',
            'probation_period' => $amendment ? $plan['probation_period'] : $base['period'],
            'unit' => $policy['unit'],
            'appeal_policy' => $settings,
        ];
        $state['appeal']['status'] = 'approved';
        return self::notice(
            $state,
            $d,
            $version,
            $amendment ? $base['outcome'] : 'probation',
            $offer['message'] . "\n\n" . $offer['plan']['terms']
        );
    }
}
