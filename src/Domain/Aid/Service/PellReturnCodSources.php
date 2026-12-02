<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\PellDisbursementReportRules;
use Domain\Aid\ValueObject\PellReturnCodRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\Exception\ConcurrentModificationException;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Cross-source verification only; callers authorize reads and verify paired account/bank facts. */
final class PellReturnCodSources
{
    public static function original(#[\SensitiveParameter] array $cash, string $returnId): array
    {
        return array_find($cash['history'], static fn(array $h): bool =>
            $h['action']['kind'] === 'return_program' && $h['action']['movement_id'] === $returnId)
        ?? throw new InvalidArgumentException(trans('Select the genuine original Pell program return.'));
    }

    public static function originalPosition(
        #[\SensitiveParameter] array $cash,
        #[\SensitiveParameter] array $original
    ): array {
        return ['id' => $cash['id'], 'version' => $original['version'], 'event_id' => $original['event_id'],
            'source_hash' => LedgerSchema::hash($original['action'])];
    }

    private static function coverage(
        #[\SensitiveParameter] array $report,
        #[\SensitiveParameter] array $original
    ): array {
        if (!$report['accepted']) {
            throw new InvalidArgumentException(trans('Select genuine accepted actual Pell disbursement records.'));
        }
        $p = $report;
        $events = PellDisbursementReportRules::reductionEvents($report['reduction_events'], $report['credit_ids']);
        $covered = 0;
        foreach ($original['action']['credit_allocations'] as $credit) {
            if (!in_array($credit['id'], $report['credit_ids'], true)) {
                continue;
            }
            if (($events[$credit['id']][$original['event_id']] ?? null) !== $credit['amount_minor']) {
                throw new InvalidArgumentException(
                    trans('The accepted report must cover the exact original reduction event.')
                );
            }
            $covered += $credit['amount_minor'];
        }
        if ($covered === 0) {
            throw new InvalidArgumentException();
        }
        return ['report' => $report['anchor'], 'source_kind' => $report['source_kind'], 'file_id' => $report['id'],
            'number' => $p['number'],
            'sequence' => $p['sequence'],
            'credit_ids' => $report['credit_ids'], 'disbursed_on' => $p['disbursed_on'],
            'gross_minor' => $p['gross_minor'], 'reduced_minor' => $p['reduced_minor'],
            'amount_minor' => $p['amount_minor'], 'return_minor' => $covered];
    }

    public static function verifiedGroup(
        #[\SensitiveParameter] array $file,
        #[\SensitiveParameter] array $original,
        #[\SensitiveParameter] array $peers,
        #[\SensitiveParameter] array $inventory
    ): array {
        $group = self::coverage($file, $original);
        $chain = PellFederalReportChain::group($peers, $file, $file['disbursed_on']);
        if (($chain['previous']['id'] ?? null) !== $file['id']) {
            throw new ConcurrentModificationException(
                trans('Reconcile the latest actual accepted COD report for each group.')
            );
        }
        PellFederalReportChain::net($file, $inventory);
        return $group;
    }

    public static function selection(
        #[\SensitiveParameter] array $cash,
        string $returnId,
        #[\SensitiveParameter] array $reportIds,
        #[\SensitiveParameter] array $peers,
        #[\SensitiveParameter] array $inventory
    ): array {
        $original = self::original($cash, $returnId);
        $byId = array_column(PellFederalReportChain::nodes($peers), null, 'id');
        $groups = [];
        foreach ($reportIds as $id) {
            $file = $byId[$id] ?? throw new InvalidArgumentException();
            $group = self::verifiedGroup($file, $original, $peers, $inventory);
            $groups[] = $group;
        }
        usort($groups, static fn(array $a, array $b): int => $a['number'] <=> $b['number']);
        PellReturnCodRules::groups($groups);
        if (array_sum(array_column($groups, 'return_minor')) !== $original['action']['amount_minor']) {
            throw new InvalidArgumentException(trans('Cover every genuine credit allocation in the original program ' .
                'return.'));
        }
        return ['return_source' => self::originalPosition($cash, $original), 'groups' => $groups];
    }

    public static function current(
        #[\SensitiveParameter] array $cash,
        string $returnId,
        #[\SensitiveParameter] array $peers,
        #[\SensitiveParameter] array $inventory
    ): ?bool {
        $decision = PellReturnCodRules::recorded($cash['state'], $returnId);
        if ($decision === null) {
            return null;
        }
        try {
            $original = self::original($cash, $returnId);
            if (
                LedgerSchema::hash($decision['return_source']) !==
                LedgerSchema::hash(self::originalPosition($cash, $original))
            ) {
                return false;
            }
            $byId = array_column(PellFederalReportChain::nodes($peers), null, 'id');
            $latest = [];
            foreach ($decision['groups'] as $group) {
                $file = $byId[$group['file_id']] ?? throw new InvalidArgumentException();
                if (LedgerSchema::hash(self::coverage($file, $original)) !== LedgerSchema::hash($group)) {
                    return false;
                }
                $chain = PellFederalReportChain::group(
                    $peers,
                    $file,
                    $file['disbursed_on']
                );
                $latest[] = $chain['previous']['id'] ?? throw new InvalidArgumentException();
            }
            self::selection($cash, $returnId, $latest, $peers, $inventory);
            return true;
        } catch (InvalidArgumentException | ConcurrentModificationException) {
            return false;
        }
    }

    public static function allCurrent(
        #[\SensitiveParameter] array $cash,
        #[\SensitiveParameter] array $peers,
        #[\SensitiveParameter] array $inventory
    ): bool {
        foreach ($cash['state']['program_returns'] as $return) {
            if (self::current($cash, $return['movement_id'], $peers, $inventory) !== true) {
                return false;
            }
        }
        return $cash['state']['program_returns'] !== [];
    }
}
