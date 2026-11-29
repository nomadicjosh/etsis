<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** SAP decisions and actual notice facts. This is not general federal eligibility or award authority. */
final class SapOutcomeRules
{
    public static function policy(array $p): void
    {
        LedgerSchema::keys($p['outcomes'], ['warnings_allowed', 'student_instructions',
            ...(array_key_exists('appeals', $p['outcomes']) ? ['appeals'] : [])]);
        if (array_key_exists('appeals', $p['outcomes'])) {
            SapAppealRules::policy($p['outcomes']['appeals']);
        }
        if (
            !is_bool($p['outcomes']['warnings_allowed']) ||
            ($p['outcomes']['warnings_allowed'] && $p['frequency'] !== 'payment_period')
        ) {
            throw new \InvalidArgumentException(trans('Warnings require SAP review after every payment period.'));
        }
        SapRules::text($p['outcomes']['student_instructions'], 2000, multiline: true);
    }

    public static function date(mixed $v): void
    {
        $date = is_string($v) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $v) : false;
        if ($date === false || $date->format('Y-m-d') !== $v) {
            throw new \InvalidArgumentException(trans('Use a valid SAP outcome date.'));
        }
    }

    public static function baseline(array $b): void
    {
        LedgerSchema::keys($b, ['status', 'reference', 'decision_version']);
        if (
            !in_array(
                $b['status'],
                ['unknown',
                'first_evaluation',
                'satisfactory',
                'warning',
                'ineligible',
                'probation',
                'plan',
                'plan_pending',
                'plan_completed'],
                true
            )
        ) {
            throw new \InvalidArgumentException();
        }
        if ($b['decision_version'] === null) {
            if (!in_array($b['status'], ['unknown', 'first_evaluation', 'satisfactory'], true)) {
                throw new \InvalidArgumentException();
            }
            if ($b['status'] === 'unknown') {
                if ($b['reference'] !== null) {
                    throw new \InvalidArgumentException();
                }
            } else {
                SapRules::text($b['reference'], 100);
            }
        } elseif (
            !is_int($b['decision_version']) || $b['decision_version'] < 1 || $b['reference'] !== null ||
            !in_array(
                $b['status'],
                ['satisfactory',
                'warning',
                'ineligible',
                'probation',
                'plan',
                'plan_pending',
                'plan_completed'],
                true
            )
        ) {
            throw new \InvalidArgumentException();
        }
    }

    public static function outcome(array $source, array $baseline, bool $warning): string
    {
        if (
            $source['voided'] || in_array(null, array_intersect_key(
                $source['result'],
                array_flip(['gpa_met', 'pace_met', 'timeframe_met'])
            ), true)
        ) {
            throw new \InvalidArgumentException(trans(
                'Complete the current, non-voided SAP measurements before deciding an ' .
                'outcome.'
            ));
        }
        if ($source['result']['status'] === 'standards_met') {
            if ($warning) {
                throw new \InvalidArgumentException();
            }
            return 'satisfactory';
        }
        if (!$warning) {
            return 'ineligible';
        }
        $policy = $source['policy']['definition'];
        if (
            !$policy['outcomes']['warnings_allowed'] || $policy['frequency'] !== 'payment_period' ||
            !$source['result']['timeframe_met'] || !in_array(
                $baseline['status'],
                ['satisfactory', 'first_evaluation'],
                true
            )
        ) {
            throw new \InvalidArgumentException(trans(
                'This review cannot grant a one-period warning. Use a documented appeal ' .
                'workflow where applicable.'
            ));
        }
        return 'warning';
    }

    public static function validate(array $d, bool $completion = false): void
    {
        if (in_array($d['kind'] ?? '', SapAppealRules::TYPES, true)) {
            SapAppealRules::validate($d);
            return;
        }
        if (($d['kind'] ?? null) === 'decision') {
            LedgerSchema::keys($d, ['kind', 'student_id', 'person_id', 'pursuit_id', 'assessment', 'period',
                'baseline', 'outcome', 'notice_id', 'decided_on', 'periods_reviewed']);
            foreach (['student_id', 'person_id', 'pursuit_id', 'notice_id'] as $key) {
                new EntityId($d[$key]);
            }
            LedgerSchema::keys($d['assessment'], ['id', 'version', 'event_id', 'definition']);
            new EntityId($d['assessment']['id']);
            new EntityId($d['assessment']['event_id']);
            if (
                !is_int($d['assessment']['version']) || $d['assessment']['version'] < 1 ||
                 $d['assessment']['version'] > 64
            ) {
                throw new \InvalidArgumentException();
            }
            $s = $d['assessment']['definition'];
            SapRules::validate($s);
            if (
                $s['kind'] !== 'student' || $s['student_id'] !== $d['student_id'] ||
                     $s['person_id'] !== $d['person_id'] ||

                $s['pursuit_id'] !== $d['pursuit_id'] ||
                     !isset($s['policy']['definition']['outcomes']) ||
                     $d['periods_reviewed'] !== true
            ) {
                throw new \InvalidArgumentException(trans(
                    'Use a reviewed assessment with published outcome instructions and ' .
                    'complete period coverage.'
                ));
            }
            self::policy($s['policy']['definition']);
            LedgerSchema::keys($d['period'], ['id', 'code', 'starts_on', 'ends_on']);
            new EntityId($d['period']['id']);
            SapRules::text($d['period']['code'], 80);
            self::date($d['period']['starts_on']);
            self::date($d['period']['ends_on']);
            self::date($d['decided_on']);
            if (
                $d['period']['starts_on'] > $d['period']['ends_on'] ||
                     (!$completion && $d['period']['starts_on'] <= $s['term']['ends_on']) ||
                $d['decided_on'] < $s['measures']['evaluated_on'] ||
                    (!$completion &&
                    $d['decided_on'] > $d['period']['ends_on'])
            ) {
                throw new \InvalidArgumentException(trans(
                    'Choose the following enrolled payment period and an actual decision date ' .
                    'within its review window.'
                ));
            }
            if (
                $completion &&
                (LedgerSchema::hash($d['period']) !== LedgerSchema::hash($s['term']) ||
                $s['measures']['remaining_milli'] !== 0)
            ) {
                throw new \InvalidArgumentException();
            }
            self::baseline($d['baseline']);
            if (
                !in_array($d['outcome'], ['satisfactory', 'warning', 'ineligible'], true) ||
                self::outcome($s, $d['baseline'], $d['outcome'] === 'warning') !== $d['outcome']
            ) {
                throw new \InvalidArgumentException();
            }
            return;
        }
        $kind = $d['kind'] ?? null;
        $extra = match ($kind) {
            'delivery' => ['channel', 'reference', 'matches_notice'],
            'delivery_voided' => ['receipt_version'], 'acknowledgment' => ['owner_id'], 'void' => [],
            default => throw new \InvalidArgumentException(),
        };
        LedgerSchema::keys($d, ['kind', 'notice_id', 'occurred_on', ...$extra]);
        new EntityId($d['notice_id']);
        self::date($d['occurred_on']);
        if ($kind === 'delivery_voided') {
            if (!is_int($d['receipt_version']) || $d['receipt_version'] < 1 || $d['receipt_version'] > 128) {
                throw new \InvalidArgumentException();
            }
        } elseif ($kind === 'delivery') {
            if ($d['matches_notice'] !== true) {
                throw new \InvalidArgumentException(trans(
                    'Confirm that the completed delivery matches this exact SAP notice.'
                ));
            }
            if (!in_array($d['channel'], ['email', 'postal', 'in_person', 'approved_system'], true)) {
                throw new \InvalidArgumentException();
            }
            SapRules::text($d['reference'], 100);
        } elseif ($kind === 'acknowledgment') {
            new EntityId($d['owner_id']);
        }
    }

    public static function pending(array $state): bool
    {
        return !$state['voided'] && $state['acknowledgments'] === [] &&
        !array_any($state['deliveries'], static fn(array $receipt): bool => !$receipt['voided']);
    }

    public static function apply(?array $state, array $d, int $version): array
    {
        if (in_array($d['kind'] ?? '', SapAppealRules::TYPES, true)) {
            if ($state === null) {
                throw new \InvalidArgumentException();
            }
            return SapAppealRules::apply($state, $d, $version);
        }
        self::validate($d);
        if ($d['kind'] === 'decision') {
            return self::decisionState($state, $d, $version, false);
        }
        if (
            $state === null || $state['voided'] || $state['decision']['notice_id'] !== $d['notice_id'] ||
            $d['occurred_on'] < $state['decision']['decided_on']
        ) {
            throw new \InvalidArgumentException(trans(
                'Use the current retained notice and an actual date after its decision.'
            ));
        }
        if ($d['kind'] === 'void') {
            SapAppealRules::blockOrdinary($state, $state['decision']);
            $state['voided'] = true;
        } elseif ($d['kind'] === 'delivery') {
            if (count($state['deliveries']) >= 16) {
                throw new \InvalidArgumentException();
            }
            if (
                array_any($state['deliveries'], static fn(array $old): bool =>
                !$old['voided'] && LedgerSchema::hash($old['receipt']) === LedgerSchema::hash($d))
            ) {
                throw new \InvalidArgumentException(trans('This completed SAP notice delivery is already recorded.'));
            }
            $state['deliveries'][] = ['version' => $version, 'receipt' => $d, 'voided' => false];
        } elseif ($d['kind'] === 'delivery_voided') {
            $found = false;
            foreach ($state['deliveries'] as &$receipt) {
                if ($receipt['version'] !== $d['receipt_version']) {
                    continue;
                }
                if ($receipt['voided'] || $d['occurred_on'] < $receipt['receipt']['occurred_on']) {
                    throw new \InvalidArgumentException();
                }
                $receipt['voided'] = true;
                $found = true;
            }
            unset($receipt);
            if (!$found) {
                throw new \InvalidArgumentException();
            }
        } else {
            if (isset($state['acknowledgments'][$d['owner_id']])) {
                throw new \InvalidArgumentException(trans('This notice is already acknowledged.'));
            }
            $state['acknowledgments'][$d['owner_id']] = $d['occurred_on'];
        }
        return $state;
    }

    public static function decisionState(
        ?array $state,
        array $d,
        int $version,
        bool $monitored,
        bool $completion = false
    ): array {
        self::validate($d, $completion);
        if ($state !== null && !$monitored) {
            SapAppealRules::blockOrdinary($state, $d);
        }
        if ($state === null) {
            if ($d['baseline']['decision_version'] !== null) {
                throw new \InvalidArgumentException();
            }
        } else {
            $old = $state['decision'];
            foreach (['student_id', 'person_id', 'pursuit_id'] as $key) {
                if ($old[$key] !== $d[$key]) {
                    throw new \InvalidArgumentException();
                }
            }
            if (
                $old['assessment']['definition']['program']['id'] !==
                $d['assessment']['definition']['program']['id']
            ) {
                throw new \InvalidArgumentException();
            }
            $same = $old['assessment']['definition']['term']['id'] === $d['assessment']['definition']['term']['id'];
            if ($same) {
                if (
                    !$state['voided'] &&
                    LedgerSchema::hash($old['period']) !== LedgerSchema::hash($d['period'])
                ) {
                    throw new \InvalidArgumentException(trans(
                        'Void the mistaken outcome before replacing its payment period.'
                    ));
                }
                if (
                    $old['baseline']['decision_version'] !== null &&
                     LedgerSchema::hash($old['baseline']) !== LedgerSchema::hash($d['baseline'])
                ) {
                    throw new \InvalidArgumentException();
                }
            } else {
                $expected = ['status' => $old['outcome'],
                     'reference' => null, 'decision_version' => $state['decision_version']];
                if (
                    $state['voided'] || $d['assessment']['definition']['term']['id'] !== $old['period']['id'] ||
                    LedgerSchema::hash($expected) !== LedgerSchema::hash($d['baseline'])
                ) {
                    throw new \InvalidArgumentException(trans(
                        'Review the previously covered payment period before advancing this SAP ' .
                        'case.'
                    ));
                }
            }
            if ($d['decided_on'] < $old['decided_on']) {
                throw new \InvalidArgumentException();
            }
        }
        $warningPeriod = isset($same) && $same ? $state['warning_period'] : null;
        if ($d['outcome'] === 'warning') {
            if (
                $warningPeriod !== null &&
                LedgerSchema::hash($warningPeriod) !== LedgerSchema::hash($d['period'])
            ) {
                throw new \InvalidArgumentException(trans(
                    'A correction or void cannot move an already recorded warning to another ' .
                    'payment period.'
                ));
            }
            $warningPeriod = $d['period'];
        }
        return ['decision' => $d, 'decision_version' => $version, 'voided' => false,
            'warning_period' => $warningPeriod, 'deliveries' => [], 'acknowledgments' => []];
    }
}
