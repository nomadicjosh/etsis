<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** External evidence stays in approved custody; these are attributed case decisions. */
final class IsirResolution
{
    public const array ACTIONS = ['conflict_opened', 'conflict_decided', 'conflict_year_added', 'source_clearance'];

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
            'conflict_year_added' => ['issue_id', 'review_year'],
            'source_clearance' => ['clearance_id', 'c_resolved', 'rule_source', 'basis_hash'],
            default => throw new \InvalidArgumentException(),
        };
        $fields = [...$fields,
            ...($action === 'conflict_opened' && array_key_exists('affected_years', $data) ? ['affected_years'] : []),
            ...($action === 'conflict_decided' && array_key_exists('review_year', $data) ? ['review_year'] : []),
            ...($action === 'source_clearance' && array_key_exists('coordination', $data) ? ['coordination'] : [])];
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
        if (array_key_exists('review_year', $data)) {
            if (!is_int($data['review_year'])) {
                throw new \InvalidArgumentException();
            }
            new AwardYear($data['review_year']);
        }
        if (array_key_exists('affected_years', $data)) {
            if (!is_array($data['affected_years'])) {
                throw new \InvalidArgumentException();
            }
            self::years($data['affected_years']);
        }
        if (array_key_exists('coordination', $data)) {
            if (!is_array($data['coordination'])) {
                throw new \InvalidArgumentException();
            }
            IsirCoordinationSnapshot::schema($data['coordination']);
            if ($data['coordination']['person_id'] !== $data['person_id']) {
                throw new \InvalidArgumentException();
            }
        }
        if ($action === 'conflict_opened') {
            IsirSchema::text($data['title'], 120);
        } elseif ($action === 'conflict_decided') {
            if (!in_array($data['decision'], ['resolved', 'reopened', 'voided', 'not_affected'], true)) {
                throw new \InvalidArgumentException();
            }
        } elseif ($action === 'source_clearance') {
            IsirSchema::text($data['rule_source'], 100);
            if (!is_bool($data['c_resolved'])) {
                throw new \InvalidArgumentException();
            }
        }
    }

    public static function years(array $years): void
    {
        if (
            !array_is_list($years) || count($years) < 1 || count($years) > 20 ||
            count(array_unique($years, SORT_REGULAR)) !== count($years)
        ) {
            throw new \InvalidArgumentException(trans('Choose one to twenty distinct affected award years.'));
        }
        foreach ($years as $year) {
            if (!is_int($year)) {
                throw new \InvalidArgumentException();
            }
            new AwardYear($year);
        }
    }

    private static function yearStates(array $issue): array
    {
        return $issue['years'] ?? [$issue['year'] => ['status' => $issue['status'],
            'acted_on' => $issue['acted_on'], 'reference' => $issue['decision_reference'] ?? $issue['reference']]];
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
        if (in_array($action, ['conflict_decided', 'conflict_year_added'], true)) {
            $issue = $r['issues'][$data['issue_id']] ?? throw new \InvalidArgumentException();
            foreach (['person_id', 'transaction_uuid', 'year'] as $key) {
                if ($data[$key] !== $issue[$key]) {
                    throw new \InvalidArgumentException();
                }
            }
            if ($issue['status'] === 'voided' || $data['acted_on'] < $issue['acted_on']) {
                throw new \InvalidArgumentException(trans('Choose a valid next decision for this retained issue.'));
            }
            if ($action === 'conflict_year_added') {
                $years = self::yearStates($issue);
                if (isset($years[$data['review_year']]) || count($years) >= 20) {
                    throw new \InvalidArgumentException(trans('Add a new affected award year to this issue.'));
                }
                $years[$data['review_year']] = ['status' => 'open', 'acted_on' => $data['acted_on'],
                    'reference' => $data['reference']];
                $issue['years'] = $years;
                $issue['status'] = 'open';
            } elseif (isset($issue['years']) && $data['decision'] !== 'voided') {
                $year = $data['review_year'] ?? throw new \InvalidArgumentException();
                $prior = $issue['years'][$year] ?? throw new \InvalidArgumentException();
                if (
                    ($data['decision'] === 'reopened' && $prior['status'] === 'open') ||
                    ($data['decision'] !== 'reopened' && $prior['status'] !== 'open')
                ) {
                    throw new \InvalidArgumentException(trans('Review each affected year using its current position.'));
                }
                $issue['years'][$year] = ['status' => $data['decision'] === 'reopened' ? 'open' : $data['decision'],
                    'acted_on' => $data['acted_on'], 'reference' => $data['reference']];
                $issue['status'] = in_array('open', array_column($issue['years'], 'status'), true)
                ? 'open' : 'resolved';
            } else {
                if (
                    isset($data['review_year']) || $data['decision'] === 'not_affected' ||
                    ($data['decision'] === 'resolved' && $issue['status'] !== 'open') ||
                    ($data['decision'] === 'reopened' && $issue['status'] !== 'resolved')
                ) {
                    throw new \InvalidArgumentException(trans('Choose a valid next decision for this retained issue.'));
                }
                $issue['status'] = $data['decision'] === 'reopened' ? 'open' : $data['decision'];
            }
            $r['issues'][$data['issue_id']] = array_replace($issue, [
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
                if (isset($data['affected_years'])) {
                    $r['issues'][$data['issue_id']]['years'] = array_fill_keys($data['affected_years'], [
                        'status' => 'open', 'acted_on' => $data['acted_on'], 'reference' => $data['reference'],
                    ]);
                }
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
                    isset($data['coordination']) &&
                    $data['coordination']['target_id'] !== IsirSchema::id($source)->value
                ) {
                    throw new \InvalidArgumentException();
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
