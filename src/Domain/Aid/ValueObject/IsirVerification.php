<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use DateTimeImmutable;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Non-FTI verification observations, not tax documents or a federal eligibility determination. */
final class IsirVerification
{
    public const array ACTIONS = ['verification_request', 'verification_void', 'verification_result',
        'verification_report'];

    public static function rules(int $year): array
    {
        if (!in_array($year, [2026, 2027], true)) {
            throw new \InvalidArgumentException(
                trans('Verification rules have not been reviewed for this award year.'),
            );
        }
        return ['award_year' => $year, 'first_days' => 60, 'change_days' => 30,
            'source' => 'FSA-AVG4-' . $year . '-' . ($year + 1) . '-reviewed-2026-11-28'];
    }

    public static function date(mixed $value): void
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($date === false || $date->format('Y-m-d') !== $value || $value < '1900-01-01') {
            throw new \InvalidArgumentException(trans('Enter a valid verification date.'));
        }
    }

    public static function schema(string $action, array $d): void
    {
        $fields = match ($action) {
            'verification_request' => ['request_id', 'person_id', 'transaction_uuid', 'group', 'requested_on',
                'reference', 'rules', 'identity_requested'],
            'verification_void' => ['request_id', 'voided_on'],
            'verification_result' => ['result_id', 'person_id', 'transaction_uuid', 'group', 'reviewed_on', 'reference',
                'financial_complete', 'identity_code', 'aware_on', 'rules', 'existing_evidence'],
            'verification_report' => ['result_id', 'person_id', 'reported_on', 'reference', 'code', 'due_on'],
            default => throw new \InvalidArgumentException(),
        };
        LedgerSchema::keys($d, [...$fields, 'input_hash',
            ...($action === 'verification_result' && array_key_exists('exclusion_id', $d) ? ['exclusion_id'] : []),
            ...($action === 'verification_void' ? [] : ['person_basis'])]);
        foreach (['input_hash', ...($action === 'verification_void' ? [] : ['person_basis'])] as $key) {
            if (!is_string($d[$key]) || preg_match('/^[a-f0-9]{64}$/D', $d[$key]) !== 1) {
                throw new \InvalidArgumentException();
            }
        }
        foreach (['request_id', 'result_id', 'person_id', 'exclusion_id'] as $field) {
            if (isset($d[$field])) {
                new EntityId($d[$field]);
            }
        }
        foreach (['requested_on', 'voided_on', 'reviewed_on', 'reported_on', 'aware_on', 'due_on'] as $field) {
            if (isset($d[$field])) {
                self::date($d[$field]);
            }
        }
        if (isset($d['reference'])) {
            IsirSchema::text($d['reference'], 100);
        }
        if (isset($d['group'])) {
            if (
                !in_array($d['group'], ['V1', 'V4', 'V5'], true) ||
                preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $d['transaction_uuid']) !== 1
            ) {
                throw new \InvalidArgumentException();
            }
            $r = $d['rules'];
            LedgerSchema::keys($r, ['award_year', 'first_days', 'change_days', 'source']);
            new AwardYear($r['award_year']);
            IsirSchema::text($r['source'], 100);
            foreach (['first_days', 'change_days'] as $key) {
                if (!is_int($r[$key]) || $r[$key] < 1 || $r[$key] > 366) {
                    throw new \InvalidArgumentException();
                }
            }
        }
        if ($action === 'verification_result') {
            if (
                !is_bool($d['financial_complete']) || !is_bool($d['existing_evidence']) ||
                ($d['group'] === 'V1' ? $d['identity_code'] !== null :
                    !in_array($d['identity_code'], [1, 2, 3, 5], true)) ||
                ($d['group'] === 'V4' && $d['financial_complete']) ||
                ($d['aware_on'] !== null && $d['aware_on'] > $d['reviewed_on'])
            ) {
                throw new \InvalidArgumentException(
                    trans('Use verification results applicable to this tracking group.'),
                );
            }
        }
        if (
            $action === 'verification_request' && (!is_bool($d['identity_requested']) ||
            ($d['group'] === 'V1' && $d['identity_requested']) || ($d['group'] === 'V4' && !$d['identity_requested']))
        ) {
            throw new \InvalidArgumentException(trans('Record whether identity documentation was actually requested.'));
        }
        if ($action === 'verification_report' && !in_array($d['code'], [1, 2, 3, 5], true)) {
            throw new \InvalidArgumentException();
        }
    }

    private static function emptyState(): array
    {
        return ['requests' => [], 'results' => [], 'reports' => [], 'current_result' => null];
    }

    public static function scope(array $s): array
    {
        $source = $s['transactions'][$s['latest']] ?? null;
        if ($s['person'] === null || $source === null || !in_array($source['verification'], ['V1', 'V4', 'V5'], true)) {
            throw new \InvalidArgumentException(
                trans('Match a person with a supported FPS verification selection first.'),
            );
        }
        return ['person_id' => $s['person']['person_id'], 'transaction_uuid' => $source['transaction_uuid'],
            'group' => $source['verification']];
    }

    public static function reporting(array $v, string $person): array
    {
        $first = null;
        $rules = null;
        foreach ($v['requests'] as $q) {
            if (
                !$q['voided'] && $q['person_id'] === $person && $q['identity_requested'] &&
                ($first === null || $q['requested_on'] < $first)
            ) {
                $first = $q['requested_on'];
                $rules = $q['rules'];
            }
        }
        $reported = null;
        foreach ($v['reports'] as $report) {
            if ($report['person_id'] === $person) {
                $reported = $report;
            }
        }
        $identity = null;
        $aware = null;
        foreach ($v['results'] as $result) {
            if ($result['person_id'] !== $person || $result['identity_code'] === null) {
                continue;
            }
            $identity = $result;
            if (
                $reported !== null && $result['identity_code'] !== $reported['code'] &&
                $result['aware_on'] !== null && ($aware === null || $result['aware_on'] < $aware)
            ) {
                $aware = $result['aware_on'];
            }
            // A result equal to the published code satisfies the current reporting comparison.
            if ($reported !== null && $result['identity_code'] === $reported['code']) {
                $aware = null;
            }
        }
        $pending = ($first !== null && $reported === null) ||
        ($reported !== null && ($identity === null || $reported['code'] !== $identity['identity_code']));
        $due = null;
        if ($pending && $reported === null) {
            $due = self::after($first, $rules['first_days']);
        } elseif ($pending && $aware !== null && $identity !== null) {
            $due = self::after($aware, $identity['rules']['change_days']);
        }
        return ['first_requested_on' => $first, 'latest_identity' => $identity, 'latest_report' => $reported,
            'pending' => $pending, 'due_on' => $due];
    }

    private static function after(string $date, int $days): string
    {
        return new DateTimeImmutable($date)->modify('+' . $days . ' days')->format('Y-m-d');
    }

    public static function summary(array $s): array
    {
        $v = $s['verification'] ?? self::emptyState();
        $person = $s['person']['person_id'] ?? null;
        $r = $v['results'][$v['current_result'] ?? ''] ?? null;
        $source = $s['transactions'][$s['latest']] ?? null;
        $reporting = $person === null ? null : self::reporting($v, $person);
        $identitySatisfied = $reporting === null || (!$reporting['pending'] &&
            (($reporting['first_requested_on'] === null && $reporting['latest_identity'] === null) ||
                in_array($reporting['latest_identity']['identity_code'] ?? null, [1, 2], true)));
        $exclusion = IsirExclusion::current($s);
        $allExcluded = $exclusion !== null && $exclusion['scope'] === 'all';
        $financialExcluded = $exclusion !== null && in_array($exclusion['scope'], ['all', 'financial'], true);
        $ready = $r !== null && $person !== null && $r['person_id'] === $person &&
        $r['transaction_uuid'] === $source['transaction_uuid'] && $r['group'] === $source['verification'] &&
        ($r['group'] === 'V4' || $r['financial_complete'] || $financialExcluded) &&
        ($r['group'] === 'V1' || in_array($r['identity_code'], [1, 2], true)) && $identitySatisfied;
        $nonRecipient = $exclusion !== null && in_array(
            $exclusion['ground'],
            ['student_death', 'not_recipient', 'post_enrollment'],
            true
        );
        $excludedIdentity = $identitySatisfied || ($nonRecipient && !($reporting['pending'] ?? false));
        $ready = $ready || ($person !== null && $excludedIdentity &&
            ($allExcluded || ($financialExcluded && $source['verification'] === 'V1')));
        return ['ready' => $ready, 'current_exclusion' => $exclusion,
            'exclusions' => array_values($s['exclusions']['items'] ?? []),
            'current_result' => $r, 'reporting' => $reporting,
            'requests' => array_values($v['requests']), 'results' => array_values($v['results']),
            'reports' => $v['reports']];
    }

    public static function apply(array $s, string $action, array $d): array
    {
        self::schema($action, $d);
        if (in_array($action, ['verification_request', 'verification_void'], true)) {
            $s = IsirExclusion::invalidate($s);
        }
        $v = $s['verification'] ?? self::emptyState();
        if ($action === 'verification_request') {
            $old = $v['requests'][$d['request_id']] ?? null;
            if ($old === null) {
                self::currentScope($s, $d);
            } else {
                $oldFacts = $old;
                $newFacts = $d;
                unset(
                    $oldFacts['voided'],
                    $oldFacts['requested_on'],
                    $oldFacts['reference'],
                    $oldFacts['input_hash'],
                    $oldFacts['person_basis'],
                    $newFacts['requested_on'],
                    $newFacts['reference'],
                    $newFacts['input_hash'],
                    $newFacts['person_basis'],
                    $oldFacts['identity_requested'],
                    $newFacts['identity_requested']
                );
                if ($old['voided'] || LedgerSchema::hash($oldFacts) !== LedgerSchema::hash($newFacts)) {
                    throw new \InvalidArgumentException(
                        trans('Retain the request scope; void an incorrect association instead.'),
                    );
                }
            }
            $v['requests'][$d['request_id']] = $d + ['voided' => false];
            $v['current_result'] = null;
        } elseif ($action === 'verification_void') {
            if (!isset($v['requests'][$d['request_id']]) || $v['requests'][$d['request_id']]['voided']) {
                throw new \InvalidArgumentException();
            }
            $v['requests'][$d['request_id']]['voided'] = true;
            $v['current_result'] = null;
        } elseif ($action === 'verification_result') {
            self::currentScope($s, $d);
            if (($d['exclusion_id'] ?? null) !== (IsirExclusion::current($s)['exclusion_id'] ?? null)) {
                throw new \InvalidArgumentException();
            }
            if (isset($v['results'][$d['result_id']])) {
                throw new \InvalidArgumentException();
            }
            $requests = array_filter($v['requests'], static fn(array $q): bool =>
                !$q['voided'] && $q['person_id'] === $d['person_id'] && $q['group'] === $d['group']);
            if (
                !$d['existing_evidence'] && ($requests === [] ||
                min(array_column($requests, 'requested_on')) > $d['reviewed_on'])
            ) {
                throw new \InvalidArgumentException(
                    trans('Record the actual request or attest that acceptable evidence was already held.'),
                );
            }
            $reporting = self::reporting($v, $d['person_id']);
            if ($d['identity_code'] === 5 && $reporting['first_requested_on'] === null) {
                throw new \InvalidArgumentException(
                    trans('A no-response result requires an actual identity-document request.'),
                );
            }
            if (
                $d['identity_code'] !== null && $reporting['latest_report'] !== null &&
                $d['identity_code'] !== $reporting['latest_report']['code'] && $d['aware_on'] === null
            ) {
                throw new \InvalidArgumentException(
                    trans('Record when the institution learned that the reported identity result changed.'),
                );
            }
            $v['results'][$d['result_id']] = $d;
            $v['current_result'] = $d['result_id'];
        } elseif ($action === 'verification_report') {
            $r = self::reporting($v, $d['person_id']);
            $result = $r['latest_identity'];
            if (
                $result === null || $result['result_id'] !== $d['result_id'] ||
                $d['code'] !== $result['identity_code'] ||
                $d['reported_on'] < $result['reviewed_on'] ||
                ($r['latest_report'] !== null && $d['reported_on'] < $r['latest_report']['reported_on']) ||
                $d['due_on'] !== ($r['due_on'] ?? $r['latest_report']['due_on'] ?? null)
            ) {
                throw new \InvalidArgumentException(
                    trans('Record the latest actual identity result and its current reporting receipt.'),
                );
            }
            foreach ($v['reports'] as $old) {
                if (
                    $old['person_id'] === $d['person_id'] && $old['reference'] === $d['reference'] &&
                    $old['reported_on'] === $d['reported_on'] && $old['code'] === $d['code']
                ) {
                    throw new \InvalidArgumentException(
                        trans('This identity-reporting receipt has already been recorded.'),
                    );
                }
            }
            $v['reports'][] = $d;
        }
        $s['verification'] = $v;
        $s['disposition'] = 'pending';
        return $s;
    }

    private static function currentScope(array $s, array $d): void
    {
        foreach (self::scope($s) as $key => $value) {
            if ($d[$key] !== $value) {
                throw new \InvalidArgumentException();
            }
        }
        if ($d['rules']['award_year'] !== $s['transactions'][$s['latest']]['year']) {
            throw new \InvalidArgumentException();
        }
    }
}
