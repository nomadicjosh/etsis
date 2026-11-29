<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\IsirResolution;
use Domain\Aid\ValueObject\IsirCoordinationSnapshot;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\ConcurrentModificationException;

use function Codefy\Framework\Helpers\trans;

/** Internal bounded source collector; callers enforce current authority and transaction boundaries. */
final readonly class IsirCoordination
{
    public function __construct(private IsirLedger $ledger)
    {
    }

    public static function budget(): HistoryReadBudget
    {
        return new HistoryReadBudget(maximumEvents: 6000, maximumBytes: 4194304, maximumMilliseconds: 3000);
    }

    public function collect(EntityId $person, EntityId $target, ?HistoryReadBudget $budget = null): array
    {
        $budget ??= self::budget();
        $rows = $this->ledger->records->forPerson($person);
        if (count($rows) > 40) {
            throw new HistoryReadLimitException();
        }
        $sources = $issues = $applications = [];
        $notBefore = '1900-01-01';
        foreach ($rows as $row) {
            $id = new EntityId($row['application_id']);
            // Avoid case-dependent row locks; all writers hold the shared authority lock.
            try {
                $r = $this->ledger->load($id, $budget, lock: false);
            } catch (ConcurrentModificationException) {
                // Retry a moving read once, within the same total replay/time allowance.
                $r = $this->ledger->load($id, $budget, lock: false);
            }
            $r ??= throw new CorruptHistoryException();
            if (!in_array($person->value, IsirLedger::people($r['history']), true)) {
                throw new CorruptHistoryException();
            }
            $latest = $r['state']['transactions'][$r['state']['latest']];
            $notBefore = max($notBefore, $latest['processed_on']);
            foreach ($r['history'] as $item) {
                if (in_array($item['action'], ['source_clearance', 'reviewed'], true)) {
                    continue;
                }
                foreach (
                    ['processed_on', 'requested_on', 'voided_on', 'reviewed_on',
                    'reported_on', 'aware_on', 'acted_on'] as $date
                ) {
                    if (isset($item['data'][$date])) {
                        $notBefore = max($notBefore, $item['data'][$date]);
                    }
                }
            }
            $applications[] = ['id' => $id->value, 'year' => $latest['year'],
                'number' => $latest['number'], 'currently_matched' =>
                    ($r['state']['person']['person_id'] ?? null) === $person->value];
            foreach ($r['state']['resolution']['issues'] ?? [] as $issue) {
                if ($issue['person_id'] === $person->value) {
                    $issues[] = ['application_id' => $id->value, 'issue' => $issue];
                    $notBefore = max($notBefore, $issue['acted_on']);
                }
            }
            if ($id->value !== $target->value) {
                $relevant = array_values(array_filter($r['history'], static fn(array $item): bool =>
                    !in_array($item['action'], ['source_clearance', 'reviewed'], true)));
                $last = $relevant[count($relevant) - 1];
                $sources[] = ['id' => $id->value, 'version' => $last['version'], 'event_id' => $last['event_id'],
                    'source_hash' => IsirCoordinationSnapshot::basis($r['state'])];
            }
        }
        $snapshot = ['person_id' => $person->value, 'target_id' => $target->value, 'sources' => $sources];
        IsirCoordinationSnapshot::schema($snapshot);
        $budget->checkTime();
        return ['snapshot' => $snapshot, 'issues' => $issues, 'applications' => $applications,
            'review_not_before' => $notBefore];
    }

    public function summary(array $state, array $collection): array
    {
        $summary = IsirResolution::summary($state);
        $related = false;
        foreach ($collection['issues'] as $item) {
            if ($item['application_id'] === $collection['snapshot']['target_id']) {
                continue;
            }
            $related = true;
            if ($item['issue']['status'] === 'open') {
                $summary['blockers'][] = 'cross_year_conflicts';
            }
        }
        $retained = $summary['current_clearance']['coordination'] ?? null;
        $current = $retained !== null && LedgerSchema::hash($retained) === LedgerSchema::hash($collection['snapshot']);
        if ($related && !$current) {
            $summary['blockers'][] = 'cross_year_review';
        }
        $summary['blockers'] = array_values(array_unique($summary['blockers']));
        $summary['intake_ready'] = $summary['blockers'] === [];
        return $summary + ['coordination_current' => $current, 'related_issues' => $collection['issues']];
    }

    public function assertClear(array $collection): void
    {
        foreach ($collection['issues'] as $item) {
            if ($item['issue']['status'] === 'open') {
                throw new \InvalidArgumentException(
                    trans('Resolve the known person conflicts across all affected award years first.'),
                );
            }
        }
    }
}
