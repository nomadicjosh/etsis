<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\FederalExchangeRules;
use Domain\Aid\ValueObject\PellCorrectionReconciliationRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\Exception\ConcurrentModificationException;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Actual school and independently qualified web checkpoints follow processing links, never arrival order. */
final class PellFederalReportChain
{
    public static function position(#[\SensitiveParameter] array $r): array
    {
        $last = $r['history'][count($r['history']) - 1];
        return ['id' => $r['id'], 'version' => $r['version'], 'event_id' => $last['event_id'],
            'source_hash' => LedgerSchema::hash($r['state'])];
    }

    public static function outcome(#[\SensitiveParameter] array $r): string
    {
        if (
            $r['state']['status'] === 'corrected_reconciled' &&
            PellCorrectionReconciliationRules::current($r['state'])
        ) {
            return 'C';
        }
        $responses = array_values(array_filter(
            $r['state']['responses'],
            static fn(array $a): bool => $a['result']['status'] !== 'received'
        ));
        if (
            $responses === [] || count(array_unique(array_map(
                static fn(array $a): string => LedgerSchema::hash($a['result']),
                $responses
            ))) !== 1
        ) {
            throw new InvalidArgumentException(trans('Reconcile the pending or contradictory federal response first.'));
        }
        $result = $responses[0]['result'];
        if (
            $result['status'] === 'matched' &&
            ($r['state']['status'] === 'accepted' ||
                ($r['state']['request']['facts']['purpose'] === 'origination' &&
                    in_array(
                        $r['state']['status'],
                        ['web_review_required', 'web_reconciled', 'review_required'],
                        true
                    )))
        ) {
            return 'A';
        }
        if (
            !in_array($r['state']['status'], ['review_required', 'resolved_retry'], true) ||
            $result['unmatched_records'] !== 0
        ) {
            throw new InvalidArgumentException();
        }
        $rejected = 0;
        foreach ($result['records'] as $record) {
            if ($record['kind'] === 'pell_disbursement' && $record['code'] === 'R') {
                ++$rejected;
            } elseif (
                !in_array($record['kind'], ['reporting_school', 'attended_school', 'student', 'pell_award'], true) ||
                $record['code'] !== 'A'
            ) {
                throw new InvalidArgumentException(trans('Resolve the federal correction or parent rejection first.'));
            }
        }
        if ($rejected !== 1) {
            throw new InvalidArgumentException();
        }
        return 'R';
    }

    public static function nodes(#[\SensitiveParameter] array $peers): array
    {
        $nodes = [];
        $documents = [];
        foreach ($peers as $root) {
            $s = $root['state'];
            $r = $s['request'];
            if ($r['facts']['purpose'] === 'disbursement' && $s['status'] !== 'released') {
                $p = $r['preview']['disbursement'];
                try {
                    $code = self::outcome($root);
                } catch (InvalidArgumentException) {
                    $code = '?';
                }
                $responses = array_values(array_filter($s['responses'], static fn(array $a): bool =>
                    $a['result']['status'] !== 'received'));
                $checkpoint = $responses === [] ? null : array_find(
                    $responses[0]['result']['records'],
                    static fn(array $a): bool => $a['kind'] === 'pell_disbursement'
                );
                $correction = $code === 'C' ? array_find(
                    $s['correction_reconciliations'],
                    static fn(array $a): bool => $a['source_kind'] === 'school'
                ) : null;
                $nodes[] = self::node(
                    $root['id'],
                    'school',
                    $correction === null ? self::position($root)
                        : FederalExchangeRules::sourcePosition($root['id'], $correction),
                    $r['facts']['origin_id'],
                    $r['facts']['previous_id'],
                    $r['facts']['credit_ids'],
                    $correction['preview'] ?? $p,
                    $correction['preview']['reduction_events'] ?? $r['basis']['reduction_events'],
                    $code,
                    $correction['preview']['previous_sequence'] ?? ($checkpoint['previous_sequence'] ?? null),
                    null,
                    $correction['preview']['reporting'] ?? array_intersect_key($r['facts'], array_flip(
                        ['enrollment_school_code', 'enrollment_status', 'enrollment_intensity', 'program']
                    ))
                );
            }
            $seen = [];
            $decisions = [...$s['web_reconciliations'], ...array_values(array_filter(
                $s['correction_reconciliations'],
                static fn(array $a): bool => $a['source_kind'] === 'web'
            ))];
            usort($decisions, static fn(array $a, array $b): int => $a['version'] <=> $b['version']);
            foreach ($decisions as $a) {
                $id = $a['web_id'] ?? $a['response_id'];
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                $observation = array_find($s['web_responses'], static fn(array $o): bool =>
                    $o['file']['id'] === $id) ?? throw new InvalidArgumentException();
                $document = $observation['file']['external_id'];
                if (isset($documents[$document])) {
                    throw new InvalidArgumentException(
                        trans('Reconcile the duplicate external checkpoint assignment.'),
                    );
                }
                $documents[$document] = true;
                $nodes[] = self::webNode(
                    $root['id'],
                    $a,
                    FederalExchangeRules::sourcePosition($root['id'], $a)
                );
            }
        }
        if (count(array_unique(array_column($nodes, 'id'))) !== count($nodes)) {
            throw new InvalidArgumentException();
        }
        return $nodes;
    }

    private static function node(
        string $id,
        string $kind,
        #[\SensitiveParameter] array $anchor,
        string $origin,
        ?string $previous,
        #[\SensitiveParameter] array $credits,
        #[\SensitiveParameter] array $preview,
        #[\SensitiveParameter] array $reductions,
        string $code,
        ?int $returnedPrevious,
        ?int $schoolSequence,
        #[\SensitiveParameter] ?array $reporting = null
    ): array {
        return ['id' => $id, 'source_kind' => $kind, 'anchor' => $anchor, 'origin_id' => $origin,
            'previous_id' => $previous, 'credit_ids' => $credits, 'code' => $code,
            'accepted' => in_array($code, ['A', 'C'], true), 'reporting' => $reporting,
            'returned_previous_sequence' => $returnedPrevious, 'last_school_sequence' => $schoolSequence,
            'reduction_events' => $reductions] + array_intersect_key($preview, array_flip([
                'number', 'sequence', 'previous_sequence', 'disbursed_on', 'period_starts_on', 'period_ends_on',
                'timezone', 'gross_minor', 'reduced_minor', 'amount_minor',
            ]));
    }

    private static function webNode(string $root, #[\SensitiveParameter] array $a, array $anchor): array
    {
        return self::node(
            $a['web_id'] ?? $a['response_id'],
            'web',
            $anchor,
            $root,
            $a['previous_id'],
            $a['credit_ids'],
            $a['preview'],
            $a['preview']['reduction_events'],
            $a['kind'] === 'reconcile_correction' ? 'C' : 'A',
            $a['preview']['previous_sequence'],
            $a['last_school_sequence'],
            $a['preview']['reporting'] ?? null
        );
    }

    private static function pending(#[\SensitiveParameter] array $peers, int $number, ?string $qualifiedRoot): void
    {
        foreach ($peers as $root) {
            if (
                $root['id'] !== $qualifiedRoot &&
                !\Domain\Aid\ValueObject\PellWebReconciliationRules::covered($root['state'], $number)
            ) {
                throw new InvalidArgumentException(trans('Independently reconcile the observed federal web activity.'));
            }
        }
    }

    public static function proposedWeb(
        #[\SensitiveParameter] array $peers,
        #[\SensitiveParameter] array $root,
        #[\SensitiveParameter] array $action
    ): array {
        self::pending($peers, $action['preview']['number'], $root['id']);
        $nodes = array_values(array_filter(self::nodes($peers), static fn(array $n): bool =>
            $n['id'] !== $action['web_id']));
        $nodes[] = self::webNode($root['id'], $action, self::position($root));
        $facts = ['origin_id' => $root['id'], 'number' => $action['preview']['number'],
            'credit_ids' => $action['credit_ids']];
        $chain = self::walk($peers, $nodes, $facts, $action['preview']['disbursed_on']);
        if (($chain['previous']['id'] ?? null) !== $action['web_id']) {
            throw new InvalidArgumentException(trans('Qualify the latest actual web checkpoint in processing order.'));
        }
        return $chain;
    }

    public static function proposedCorrection(
        #[\SensitiveParameter] array $peers,
        #[\SensitiveParameter] array $root,
        #[\SensitiveParameter] array $action
    ): array {
        $web = $action['source_kind'] === 'web';
        $id = $web ? $action['response_id'] : $root['id'];
        self::pending($peers, $action['preview']['number'], $root['id']);
        $nodes = array_values(array_filter(self::nodes($peers), static fn(array $n): bool => $n['id'] !== $id));
        $origin = $web ? $root['id'] : $root['state']['request']['facts']['origin_id'];
        $nodes[] = self::node(
            $id,
            $action['source_kind'],
            self::position($root),
            $origin,
            $action['previous_id'],
            $action['credit_ids'],
            $action['preview'],
            $action['preview']['reduction_events'],
            'C',
            $action['preview']['previous_sequence'],
            $web ? $action['last_school_sequence'] : null,
            $action['preview']['reporting']
        );
        $chain = self::walk(
            $peers,
            $nodes,
            ['origin_id' => $origin,
            'number' => $action['preview']['number'], 'credit_ids' => $action['credit_ids']],
            $action['preview']['disbursed_on']
        );
        if (($chain['previous']['id'] ?? null) !== $id) {
            throw new InvalidArgumentException(
                trans('Qualify the latest actual corrected checkpoint in processing order.')
            );
        }
        return $chain;
    }

    public static function group(
        #[\SensitiveParameter] array $peers,
        #[\SensitiveParameter] array $facts,
        string $disbursedOn
    ): array {
        self::pending($peers, $facts['number'], null);
        return self::walk($peers, self::nodes($peers), $facts, $disbursedOn);
    }

    private static function walk(
        #[\SensitiveParameter] array $peers,
        #[\SensitiveParameter] array $nodes,
        #[\SensitiveParameter] array $facts,
        string $disbursedOn
    ): array {
        $byId = array_column($peers, null, 'id');
        $origin = $byId[$facts['origin_id']] ?? throw new InvalidArgumentException();
        if ($origin['state']['request']['facts']['purpose'] !== 'origination' || self::outcome($origin) !== 'A') {
            throw new InvalidArgumentException(trans('Select the genuinely accepted original Pell origination.'));
        }
        $same = [];
        foreach ($nodes as $node) {
            if ($node['number'] === $facts['number']) {
                $same[$node['id']] = $node;
            } elseif (array_intersect($node['credit_ids'], $facts['credit_ids']) !== []) {
                throw new InvalidArgumentException(trans('A genuine credit already belongs to another federal ' .
                    'disbursement.'));
            }
        }
        $children = [];
        foreach ($same as $node) {
            $key = $node['previous_id'] ?? '';
            if (isset($children[$key]) || ($key !== '' && !isset($same[$key]))) {
                throw new InvalidArgumentException(
                    trans('Reconcile the missing or competing federal processing links.'),
                );
            }
            $children[$key] = $node;
        }
        $ordered = [];
        $last = null;
        $lastAccepted = null;
        $school = $web = 0;
        $ids = $facts['credit_ids'];
        sort($ids);
        while (($node = $children[$last ?? ''] ?? null) !== null) {
            if (count($ordered) >= count($same)) {
                throw new InvalidArgumentException();
            }
            $selected = $node['credit_ids'];
            sort($selected);
            if (
                $node['origin_id'] !== $facts['origin_id'] || $selected !== $ids ||
                $node['disbursed_on'] !== $disbursedOn || !in_array($node['code'], ['A', 'R', 'C'], true)
            ) {
                throw new InvalidArgumentException(trans('Preserve the original identity, disbursement date and ' .
                    'credit group; resolve pending or corrected records.'));
            }
            if ($ordered !== []) {
                foreach (['period_starts_on', 'period_ends_on', 'timezone'] as $key) {
                    if ($node[$key] !== $ordered[0][$key]) {
                        throw new InvalidArgumentException(
                            trans('Preserve the original reporting period and timezone.'),
                        );
                    }
                }
            }
            if ($node['source_kind'] === 'school') {
                if (
                    $node['sequence'] !== $school + 1 || $node['previous_sequence'] !== $lastAccepted ||
                    ($node['accepted'] ? $node['returned_previous_sequence'] !== $lastAccepted :
                        ($node['returned_previous_sequence'] !== null &&
                            $node['returned_previous_sequence'] !== $lastAccepted))
                ) {
                    throw new InvalidArgumentException(
                        trans('Reconcile the actual school and prior federal counters.'),
                    );
                }
                if ($node['accepted']) {
                    $school = $node['sequence'];
                }
            } else {
                if (
                    $node['sequence'] <= $web ||
                    ($ordered !== [] && $node['sequence'] !== ($web === 0 ? 66 : $web + 1)) ||
                    ($ordered !== [] && $node['last_school_sequence'] !== $school) ||
                    ($ordered !== [] && $node['returned_previous_sequence'] !== $lastAccepted)
                ) {
                    throw new InvalidArgumentException(
                        trans('Reconcile the actual web processing order and qualified school counter.')
                    );
                }
                $web = $node['sequence'];
                $school = $node['last_school_sequence'];
            }
            if ($node['accepted']) {
                $lastAccepted = $node['sequence'];
            }
            $last = $node['id'];
            $ordered[] = $node;
        }
        if (count($ordered) !== count($same)) {
            throw new InvalidArgumentException(trans('Reconcile the incomplete or cyclic federal processing history.'));
        }
        return ['origin' => $origin, 'items' => $ordered,
            'previous' => $ordered === [] ? null : $ordered[count($ordered) - 1],
            'last_accepted' => $lastAccepted, 'next_sequence' => $school + 1, 'accepted' => $lastAccepted !== null];
    }

    public static function resolutionCurrent(#[\SensitiveParameter] array $r, #[\SensitiveParameter] array $peers): bool
    {
        if ($r['state']['status'] !== 'resolved_retry' || $r['state']['retry_resolutions'] === []) {
            return false;
        }
        $last = $r['state']['retry_resolutions'][count($r['state']['retry_resolutions']) - 1];
        $target = array_find($peers, static fn(array $p): bool => $p['id'] === $last['accepted_id']);
        if (
            $target === null ||
            LedgerSchema::hash(self::position($target)) !== LedgerSchema::hash($last['basis']['accepted'])
        ) {
            return false;
        }
        try {
            if (self::outcome($r) !== 'R' || self::outcome($target) !== 'A') {
                return false;
            }
            $chain = self::group(
                $peers,
                $r['state']['request']['facts'],
                $r['state']['request']['preview']['disbursement']['disbursed_on']
            );
            $ids = array_column($chain['items'], 'id');
            $ri = array_search($r['id'], $ids, true);
            $ti = array_search($target['id'], $ids, true);
            return $ri !== false && $ti !== false && $ri < $ti &&
            $r['state']['request']['preview']['disbursement']['sequence'] ===
            $target['state']['request']['preview']['disbursement']['sequence'];
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    public static function net(#[\SensitiveParameter] array $node, #[\SensitiveParameter] array $inventory): void
    {
        $credits = array_column($inventory, null, 'credit_id');
        $gross = $reduced = $net = 0;
        foreach ($node['credit_ids'] as $id) {
            $credit = $credits[$id] ?? throw new InvalidArgumentException();
            foreach (['disbursed_on', 'period_starts_on', 'period_ends_on', 'timezone'] as $key) {
                if ($credit[$key] !== $node[$key]) {
                    throw new ConcurrentModificationException();
                }
            }
            $gross += $credit['gross_minor'];
            $reduced += $credit['reduced_minor'];
            $net += $credit['net_minor'];
        }
        if ($gross !== $node['gross_minor'] || $reduced !== $node['reduced_minor'] || $net !== $node['amount_minor']) {
            throw new ConcurrentModificationException(trans('Reconcile the accepted checkpoint against genuine ' .
                'current net credits.'));
        }
    }

    public static function financialCurrent(
        #[\SensitiveParameter] array $peers,
        #[\SensitiveParameter] array $inventory,
        ?string $origin = null
    ): bool {
        try {
            foreach (PellFederalReportChain::nodes($peers) as $node) {
                if (
                    ($node['source_kind'] !== 'web' && $node['code'] !== 'C') ||
                    ($origin !== null && $node['origin_id'] !== $origin)
                ) {
                    continue;
                }
                $chain = PellFederalReportChain::group($peers, $node, $node['disbursed_on']);
                $last = $chain['previous'] ?? throw new InvalidArgumentException();
                if (!$last['accepted']) {
                    return false;
                }
                self::net($last, $inventory);
            }
            return true;
        } catch (InvalidArgumentException | ConcurrentModificationException) {
            return false;
        }
    }
}
