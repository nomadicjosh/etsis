<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\PellLessThanHalfCosts;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Bounded actual institutional decisions; qualified external counters include, rather than replace, these facts. */
final readonly class PellCostHistory
{
    public function __construct(private EligibilityLedger $ledger)
    {
    }

    public static function claimsHash(#[\SensitiveParameter] array $inventory): string
    {
        PellLessThanHalfCosts::validateInventory($inventory);
        return LedgerSchema::hash(array_values(array_map(
            static fn(array $row): array => array_intersect_key($row, array_flip([
                'id', 'period_id', 'starts_on', 'ends_on', 'claimed_thirds', 'observation_hash',
            ])),
            array_filter($inventory, static fn(array $row): bool => $row['claimed_thirds'] > 0)
        )));
    }

    private static function position(string $id, #[\SensitiveParameter] array $item): array
    {
        $d = $item['definition'];
        $cost = $d['pell_review']['cost_review'] ?? null;
        $claim = !$d['voided'] && ($cost['scope'] ?? null) === PellLessThanHalfCosts::SCOPE &&
        ($cost['less_half']['include_living'] ?? false);
        return ['id' => $id, 'version' => $item['version'], 'event_id' => $item['event_id'],
            'source_hash' => LedgerSchema::hash($d), 'period_id' => $d['period']['id'],
            'starts_on' => $d['period']['starts_on'], 'ends_on' => $d['period']['ends_on'],
            'claimed_thirds' => $claim ? ($cost['calendar'] === 'semester' ? 3 : 2) : 0,
            'observation_hash' => $claim ? LedgerSchema::hash(array_diff_key(
                $cost['less_half']['history'],
                ['institution' => true, 'period' => true]
            )) : null];
    }

    public function capture(
        #[\SensitiveParameter] array $scope,
        EntityId $target,
        ?HistoryReadBudget $budget = null
    ): array {
        $budget ??= EligibilitySources::budget();
        $after = null;
        $inventory = [];
        $seen = [];
        do {
            $rows = $this->ledger->records->page(new EntityId($scope['student_id']), $after);
            foreach (array_slice($rows, 0, 20) as $row) {
                if (isset($seen[$row['id']]) || count($seen) >= 41) {
                    throw new \InvalidArgumentException(trans(
                        'The complete cost-history inventory exceeds its bound.'
                    ));
                }
                $seen[$row['id']] = true;
                if ($row['id'] === $target->value) {
                    continue;
                }
                $r = $this->ledger->load(new EntityId($row['id']), $budget) ?? throw new CorruptHistoryException();
                if (
                    $r['definition']['student_id'] !== $scope['student_id'] ||
                    $r['definition']['person_id'] !== $scope['person_id']
                ) {
                    throw new AccessDeniedException();
                }
                $inventory[] = self::position($r['id'], $r['history'][$r['version'] - 1]);
                if (count($inventory) > 40) {
                    throw new \InvalidArgumentException();
                }
            }
            $after = count($rows) > 20 ? new EntityId($rows[19]['id']) : null;
        } while ($after !== null);
        usort($inventory, static fn(array $a, array $b): int => strcmp($a['id'], $b['id']));
        PellLessThanHalfCosts::validateInventory($inventory);
        return $inventory;
    }

    public function verify(#[\SensitiveParameter] array $definition, ?HistoryReadBudget $budget = null): void
    {
        $inventory = $definition['pell_review']['cost_review']['less_half']['history']['institution'] ?? null;
        if ($inventory === null) {
            return;
        }
        $budget ??= EligibilitySources::budget();
        foreach ($inventory as $position) {
            $r = $this->ledger->load(new EntityId($position['id']), $budget) ?? throw new CorruptHistoryException();
            $item = $r['history'][$position['version'] - 1] ?? throw new CorruptHistoryException();
            if (
                $item['definition']['student_id'] !== $definition['student_id'] ||
                $item['definition']['person_id'] !== $definition['person_id'] ||
                LedgerSchema::hash($position) !== LedgerSchema::hash(self::position($r['id'], $item))
            ) {
                throw new CorruptHistoryException();
            }
        }
    }
}
