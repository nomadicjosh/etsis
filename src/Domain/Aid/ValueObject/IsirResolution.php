<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** External evidence stays in approved custody; these are attributed case decisions. */
final class IsirResolution
{
    public const array ACTIONS = ['conflict_opened', 'conflict_decided', 'source_clearance'];

    public static function scope(array $state): array
    {
        if ($state['person'] === null) {
            throw new \InvalidArgumentException(trans('Match an existing person before recording source follow-up.'));
        }
        $source = $state['transactions'][$state['latest']];
        return [
            'person_id' => $state['person']['person_id'],
            'transaction_uuid' => $source['transaction_uuid'],
            'year' => $source['year'],
        ];
    }

    public static function rule(int $year): string
    {
        if (!in_array($year, [2026, 2027], true)) {
            throw new \InvalidArgumentException(
                trans('Source-review rules have not been reviewed for this award year.'),
            );
        }
        return 'FSA-AVG1-5-' . $year . '-' . ($year + 1) . '-reviewed-2026-11-28';
    }

    public static function schema(string $action, array $data): void
    {
        $fields = match ($action) {
            'conflict_opened' => ['issue_id', 'title'],
            'conflict_decided' => ['issue_id', 'decision'],
            'source_clearance' => ['clearance_id', 'c_resolved', 'rule_source', 'basis_hash'],
            default => throw new \InvalidArgumentException(),
        };
        LedgerSchema::keys($data, [...$fields, 'person_id', 'transaction_uuid', 'year', 'acted_on',
            'reference', 'input_hash', 'person_basis']);
        foreach (['person_id', ...($action === 'source_clearance' ? ['clearance_id'] : ['issue_id'])] as $key) {
            new EntityId($data[$key]);
        }
        new AwardYear($data['year']);
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $data['transaction_uuid']) !== 1) {
            throw new \InvalidArgumentException();
        }
        foreach (['input_hash', 'person_basis', ...($action === 'source_clearance' ? ['basis_hash'] : [])] as $key) {
            if (!is_string($data[$key]) || preg_match('/^[a-f0-9]{64}$/D', $data[$key]) !== 1) {
                throw new \InvalidArgumentException();
            }
        }
        IsirVerification::date($data['acted_on']);
        IsirSchema::text($data['reference'], 100);
        if ($action === 'conflict_opened') {
            IsirSchema::text($data['title'], 120);
        } elseif ($action === 'conflict_decided') {
            if (!in_array($data['decision'], ['resolved', 'reopened', 'voided'], true)) {
                throw new \InvalidArgumentException();
            }
        } else {
            IsirSchema::text($data['rule_source'], 100);
            if (!is_bool($data['c_resolved'])) {
                throw new \InvalidArgumentException();
            }
        }
    }

    private static function emptyState(): array
    {
        return ['issues' => [], 'clearances' => [], 'current_clearance' => null];
    }

    public static function basis(array $state): string
    {
        return LedgerSchema::hash([
            'person' => $state['person'],
            'source' => $state['transactions'][$state['latest']],
            'verification' => $state['verification'] ?? null,
            'issues' => $state['resolution']['issues'] ?? [],
            ...(isset($state['exclusions']) ? ['exclusions' => $state['exclusions']] : []),
        ]);
    }

    public static function blockers(array $state, bool $cReviewed = false): array
    {
        $source = $state['transactions'][$state['latest']];
        $verification = IsirVerification::summary($state);
        $reasons = [];
        if ($state['person'] === null) {
            $reasons[] = 'unmatched';
        }
        if ($source['rejects'] !== []) {
            $reasons[] = 'rejects';
        }
        if ($source['status'] !== 'Processed') {
            $reasons[] = 'status';
        }
        if ($source['sai'] === null) {
            $reasons[] = 'sai';
        }
        if ($source['verification'] !== '' && !$verification['ready']) {
            $reasons[] = 'verification';
        }
        if ($verification['reporting']['pending'] ?? false) {
            $reasons[] = 'identity_reporting';
        }
        foreach ($state['resolution']['issues'] ?? [] as $issue) {
            if ($issue['person_id'] === ($state['person']['person_id'] ?? null) && $issue['status'] === 'open') {
                $reasons[] = 'conflicts';
                break;
            }
        }
        if ($source['c_flag'] && !$cReviewed) {
            $reasons[] = 'c_flag_review';
        }
        return $reasons;
    }

    public static function summary(array $state): array
    {
        $r = $state['resolution'] ?? self::emptyState();
        $clearance = $r['clearances'][$r['current_clearance'] ?? ''] ?? null;
        if ($clearance !== null && $clearance['basis_hash'] !== self::basis($state)) {
            $clearance = null;
        }
        $blockers = self::blockers($state, $clearance !== null && $clearance['c_resolved']);
        $relevant = array_filter($r['issues'], static fn(array $issue): bool =>
            $issue['person_id'] === ($state['person']['person_id'] ?? null) && $issue['status'] !== 'voided');
        if ($clearance === null && $relevant !== []) {
            $blockers[] = 'clearance_required';
        }
        return [
            'intake_ready' => $blockers === [],
            'blockers' => $blockers,
            'current_clearance' => $clearance,
            'issues' => array_values($r['issues']),
            'clearances' => array_values($r['clearances']),
        ];
    }

    public static function apply(array $state, string $action, array $data): array
    {
        self::schema($action, $data);
        $r = $state['resolution'] ?? self::emptyState();
        if ($action === 'conflict_decided') {
            $issue = $r['issues'][$data['issue_id']] ?? throw new \InvalidArgumentException();
            foreach (['person_id', 'transaction_uuid', 'year'] as $key) {
                if ($data[$key] !== $issue[$key]) {
                    throw new \InvalidArgumentException();
                }
            }
            if (
                $issue['status'] === 'voided' || $data['acted_on'] < $issue['acted_on'] ||
                ($data['decision'] === 'resolved' && $issue['status'] !== 'open') ||
                ($data['decision'] === 'reopened' && $issue['status'] !== 'resolved')
            ) {
                throw new \InvalidArgumentException(trans('Choose a valid next decision for this retained issue.'));
            }
            $r['issues'][$data['issue_id']] = array_replace($issue, [
                'status' => $data['decision'] === 'reopened' ? 'open' : $data['decision'],
                'acted_on' => $data['acted_on'], 'decision_reference' => $data['reference'],
            ]);
            $r['current_clearance'] = null;
        } else {
            foreach (self::scope($state) as $key => $value) {
                if ($data[$key] !== $value) {
                    throw new \InvalidArgumentException();
                }
            }
            if ($action === 'conflict_opened') {
                if (isset($r['issues'][$data['issue_id']])) {
                    throw new \InvalidArgumentException();
                }
                $r['issues'][$data['issue_id']] = $data + [
                    'status' => 'open', 'opened_on' => $data['acted_on'], 'decision_reference' => null,
                ];
                $r['current_clearance'] = null;
            } else {
                $source = $state['transactions'][$state['latest']];
                $dates = [$source['processed_on']];
                foreach ($r['issues'] as $issue) {
                    if ($issue['person_id'] === $data['person_id']) {
                        $dates[] = $issue['acted_on'];
                    }
                }
                if (
                    self::blockers($state, $data['c_resolved']) !== [] ||
                    $data['c_resolved'] !== $source['c_flag'] || $data['acted_on'] < max($dates) ||
                    $data['basis_hash'] !== self::basis($state) || isset($r['clearances'][$data['clearance_id']])
                ) {
                    throw new \InvalidArgumentException(
                        trans(
                            'Resolve source issues and review their evidence before completing source review.',
                        ),
                    );
                }
                $r['clearances'][$data['clearance_id']] = $data;
                $r['current_clearance'] = $data['clearance_id'];
            }
        }
        $state['resolution'] = $r;
        $state['disposition'] = 'pending';
        return $state;
    }
}
