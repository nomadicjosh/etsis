<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

use Domain\Finance\Event\JournalWasPosted;
use Domain\Finance\Event\JournalWasReversed;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Payments\Event\ProcessorJournalLinkWasRecorded;
use Domain\Payments\Repository\SettlementRepository;
use Domain\Payments\ValueObject\ProcessorJournalLinkId;
use Domain\Payments\ValueObject\SettlementSchema;
use Domain\Payments\ValueObject\JournalAllocations;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\ValueObject\DerivedIdentity;

use function Codefy\Framework\Helpers\trans;

/** Internal journal/source reader and allocation ledger; callers authorize and own transactions. */
final readonly class ProcessorJournalLinks
{
    public function __construct(private SettlementRepository $records, private HistoricalEventStore $history)
    {
    }

    private function stream(EntityId $id): StreamReference
    {
        return new StreamReference(new ProcessorJournalLinkId($id->value), 'processor_journal_link');
    }

    public function load(EntityId $journal, ?HistoryReadBudget $budget = null): array
    {
        $budget ??= new HistoryReadBudget(maximumEvents: 64, maximumBytes: 262144, maximumMilliseconds: 1500);
        $items = $active = [];
        $cursor = null;
        $prior = null;
        $allocated = false;
        do {
            $page = $budget->page($this->history, $this->stream($journal), $cursor);
            foreach ($page->events as $stored) {
                $e = $stored->event;
                $p = $e->payload();
                $d = $p['definition'];
                $c = $stored->context;
                $n = count($items) + 1;
                $id = $d['settlement_id'];
                if (
                    !($e instanceof ProcessorJournalLinkWasRecorded) || $e->playhead() !== $n || $n > 64 ||
                    (string) $e->aggregateId() !== $journal->value || $d['journal_id'] !== $journal->value ||
                    $c->actor === null || $c->origin !== 'command' || $c->reason === null ||
                    $c->correlation?->value !== $p['operation_id'] ||
                    $p['intent'] !== LedgerSchema::hash([$d, $c->reason]) ||
                    ($prior !== null && $prior['journal_event_id'] !== $d['journal_event_id'])
                ) {
                    throw new CorruptHistoryException();
                }
                if (isset($d['allocation'])) {
                    $allocated = true;
                    $a = $d['allocation'];
                    if ($d['linked']) {
                        if (
                            isset($active[$id]) || $a['claim_version'] !== $n ||
                            array_any($active, static fn (array $r): bool => !isset($r['definition']['allocation']))
                        ) {
                            throw new CorruptHistoryException();
                        }
                    } elseif (
                        !isset($active[$id]) || $active[$id]['version'] !== $a['claim_version'] ||
                        !isset($active[$id]['definition']['allocation']) ||
                        LedgerSchema::hash($active[$id]['definition']['allocation']) !== LedgerSchema::hash($a)
                    ) {
                        throw new CorruptHistoryException();
                    }
                } elseif (
                    $allocated || $d['linked'] !== ($n % 2 === 1) ||
                    ($d['linked'] ? $active !== [] : !isset($active[$id]))
                ) {
                    // Earlier exclusive claim/release decisions retain their original contract.
                    throw new CorruptHistoryException();
                }
                $item = ['version' => $n, 'definition' => $d, 'event_id' => (string) $e->eventId(),
                    'operation_id' => $p['operation_id'], 'actor_id' => $c->actor->value, 'reason' => $c->reason];
                $items[] = $item;
                if ($d['linked']) {
                    $active[$id] = $item;
                } else {
                    unset($active[$id]);
                }
                $prior = $d;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return ['version' => count($items), 'definition' => $prior, 'history' => $items, 'active' => $active];
    }

    /** Reproduce every prefix; an old over-allocation cannot disappear behind a later release. */
    private function remaining(array $journal, #[\SensitiveParameter] array $state): array
    {
        $full = JournalAllocations::totals($journal['lines']);
        $remaining = $full;
        foreach ($state['history'] as $claim) {
            $d = $claim['definition'];
            if (!isset($d['allocation'])) {
                $remaining = $d['linked'] ? array_fill_keys(array_keys($full), 0) : $full;
                continue;
            }
            $lines = $d['allocation']['lines'];
            try {
                if ($d['linked']) {
                    $remaining = JournalAllocations::subtract($remaining, $lines);
                } else {
                    foreach ($lines as $line) {
                        $remaining[$line['account_id']] += $line['minor'];
                    }
                }
            } catch (\InvalidArgumentException) {
                throw new CorruptHistoryException();
            }
        }
        return $remaining;
    }

    public function summary(EntityId $journal, ?HistoryReadBudget $budget = null): array
    {
        $budget ??= StatementAccountingSources::budget();
        $j = $this->journal($journal, $budget, true);
        $state = $this->load($journal, $budget);
        $remaining = $this->remaining($j, $state);
        foreach ($state['active'] as $claim) {
            $this->verifyActive($claim, $j, $budget);
        }
        return ['complete' => array_filter($remaining) === [], 'remaining' => array_map(
            static fn (string $id, int $minor): array => ['account_id' => $id, 'minor' => $minor],
            array_keys($remaining),
            array_values($remaining),
        ), 'version' => $state['version'], 'allocations' => array_map(
            static fn (array $r): array => ['settlement_id' => $r['definition']['settlement_id'],
                'claim_version' => $r['version'], 'lines' => $r['definition']['allocation']['lines'] ?? $j['lines']],
            array_values($state['active']),
        )];
    }

    private function verifyActive(array $claim, array $journal, HistoryReadBudget $budget): void
    {
        $id = new EntityId($claim['definition']['settlement_id']);
        $stream = new StreamReference(
            new \Domain\Payments\ValueObject\ProcessorSettlementId($id->value),
            'processor_settlement'
        );
        $cursor = null;
        $stored = null;
        $version = 0;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion > 64) {
                throw new CorruptHistoryException();
            }
            foreach ($page->events as $entry) {
                if ($entry->event->playhead() !== ++$version || (string) $entry->event->aggregateId() !== $id->value) {
                    throw new CorruptHistoryException();
                }
                $stored = $entry;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $row = $this->records->find($id);
        $d = $stored?->event->payload()['definition'] ?? null;
        if (
            !($stored?->event instanceof \Domain\Payments\Event\ProcessorSettlementWasRecorded) ||
            $row === null || (int) $row['version'] !== $stored->event->playhead() ||
            $version !== $page->throughVersion || $stored->context->origin !== 'command' ||
            $row['event_id'] !== (string) $stored->event->eventId() || $row['source_hash'] !== LedgerSchema::hash($d) ||
            $row['journal_id'] !== $journal['id'] || $row['state'] !== 'reconcile' ||
            $row['currency'] !== $d['source']['currency'] || $row['kind'] !== $d['source']['kind'] ||
            $d['action'] !== 'reconcile' || $d['journal_id'] !== $journal['id'] ||
            $d['source']['currency'] !== $journal['currency'] ||
            SettlementSchema::id($d['source'])->value !== $id->value ||
            ($d['existing_journal']['event_id'] ?? null) !== $journal['event_id'] ||
            ($d['existing_journal']['link_version'] ?? null) !== $claim['version'] ||
            $stored->context->actor?->value !== $claim['actor_id'] ||
            $stored->context->correlation?->value !== $claim['operation_id'] ||
            $stored->context->reason !== $claim['reason'] ||
            $stored->event->payload()['operation_id'] !== $claim['operation_id'] ||
            $stored->event->payload()['intent'] !== LedgerSchema::hash([$d, $claim['reason']]) ||
            LedgerSchema::hash(JournalAllocations::expected($d)) !== LedgerSchema::hash(
                $claim['definition']['allocation']['lines'] ?? JournalAllocations::expected($d),
            )
        ) {
            throw new CorruptHistoryException();
        }
    }

    public function complete(array $d, ?HistoryReadBudget $budget = null): bool
    {
        return $this->summary(new EntityId($d['journal_id']), $budget)['complete'];
    }

    public function journal(EntityId $id, HistoryReadBudget $budget, bool $allowReversed = false): array
    {
        $page = $budget->page($this->history, new StreamReference(new JournalId($id->value), 'journal'));
        $stored = $page->events[0] ?? null;
        $row = $this->records->journal($id);
        if (
            !($stored?->event instanceof JournalWasPosted) || $stored->event->playhead() !== 1 ||
            $page->nextCursor !== null || $page->throughVersion > 2 ||
            ($page->throughVersion === 2 && !(($page->events[1]->event ?? null) instanceof JournalWasReversed))
        ) {
            throw new \InvalidArgumentException(trans('Choose a genuine recorded manual journal.'));
        }
        $p = $stored->event->payload();
        foreach (['reference', 'currency', 'posted_on'] as $key) {
            if ($row === null || $row[$key] !== $p[$key]) {
                throw new CorruptHistoryException();
            }
        }
        $accounting = $stored->event->metadata()['ledger_accounting'] ?? null;
        if ($accounting !== null && $accounting['source'] === null) {
            $this->configuration($accounting, $p['posted_on'], $p['currency'], $budget);
        }
        $eligible = $accounting !== null && $accounting['source'] === null && $stored->context->origin === 'command' &&
        ($allowReversed || $page->throughVersion === 1);
        return ['id' => $id->value, 'event_id' => (string) $stored->event->eventId(), 'eligible' => $eligible,
            'reference' => $p['reference'], 'currency' => $p['currency'], 'posted_on' => $p['posted_on'],
            'lines' => $p['lines']];
    }

    private function configuration(
        array $accounting,
        string $postedOn,
        string $currency,
        HistoryReadBudget $budget,
    ): void {
        $stream = new StreamReference(
            new \Domain\Finance\ValueObject\LedgerBookId($accounting['book_id']),
            'ledger_book'
        );
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            foreach ($page->events as $stored) {
                if ((string) $stored->event->eventId() !== $accounting['configuration_event_id']) {
                    continue;
                }
                if (
                    !($stored->event instanceof \Domain\Finance\Event\LedgerBookWasPublished) ||
                    $stored->event->payload()['definition']['currency'] !== $currency
                ) {
                    throw new CorruptHistoryException();
                }
                $period = array_find(
                    $stored->event->payload()['definition']['periods'],
                    static fn(array $r): bool => $r['id'] === $accounting['period_id']
                );
                if ($period === null || $postedOn < $period['starts_on'] || $postedOn > $period['ends_on']) {
                    throw new CorruptHistoryException();
                }
                return;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        throw new CorruptHistoryException();
    }

    public function prepare(#[\SensitiveParameter] array $d, EntityId $journal, bool $allocate = false): array
    {
        $budget = StatementAccountingSources::budget();
        $j = $this->journal($journal, $budget);
        $state = $this->load($journal, $budget);
        if (
            !$j['eligible'] || $state['version'] + count($state['active']) + 2 > 64 ||
            $j['currency'] !== $d['source']['currency'] || $j['posted_on'] !== $d['posted_on'] ||
            $d['journal_id'] === null || isset($state['active'][SettlementSchema::id($d['source'])->value])
        ) {
            throw new \InvalidArgumentException(trans(
                'Choose an available matching manual journal with known accounting history.'
            ));
        }
        $lines = JournalAllocations::expected($d);
        if (!$allocate) {
            $actual = $j['lines'];
            usort($actual, static fn (array $a, array $b): int => strcmp($a['account_id'], $b['account_id']));
            if ($state['active'] !== [] || LedgerSchema::hash($actual) !== LedgerSchema::hash($lines)) {
                throw new \InvalidArgumentException(trans(
                    'The original journal lines must exactly match this provider item and its accounts.'
                ));
            }
        }
        JournalAllocations::subtract($this->remaining($j, $state), $lines);
        return ['event_id' => $j['event_id'], 'link_version' => $state['version'] + 1,
            'reference' => $j['reference'], 'allocation' => $lines];
    }

    public function verify(
        #[\SensitiveParameter] array $d,
        ?HistoryReadBudget $budget = null,
        bool $current = false,
        ?EventContext $context = null,
    ): array {
        $budget ??= StatementAccountingSources::budget();
        $j = $this->journal(new EntityId($d['journal_id']), $budget, !$current);
        $ref = $d['existing_journal'];
        $state = $this->load(new EntityId($d['journal_id']), $budget);
        $pub = $state['history'][$ref['link_version'] - 1] ?? throw new CorruptHistoryException();
        $link = $pub['definition'];
        $id = SettlementSchema::id($d['source'])->value;
        $expected = JournalAllocations::expected($d);
        $actual = $j['lines'];
        usort($actual, static fn (array $a, array $b): int => strcmp($a['account_id'], $b['account_id']));
        $this->remaining($j, $state);
        if ($current && !$j['eligible']) {
            throw new \InvalidArgumentException(trans('The associated manual journal is no longer active.'));
        }
        if (
            !$j['eligible'] || $j['event_id'] !== $ref['event_id'] || $j['reference'] !== $ref['reference'] ||
            $link['settlement_id'] !== $id || !$link['linked'] ||
            $link['journal_event_id'] !== $ref['event_id'] || $j['currency'] !== $d['source']['currency'] ||
            ($d['action'] === 'reconcile' && $j['posted_on'] !== $d['posted_on']) ||
            (isset($ref['allocation']) ? (!isset($link['allocation']) ||
                $link['allocation']['claim_version'] !== $ref['link_version'] ||
                LedgerSchema::hash($ref['allocation']) !== LedgerSchema::hash($expected) ||
                LedgerSchema::hash($ref['allocation']) !== LedgerSchema::hash($link['allocation']['lines'])) :
                (isset($link['allocation']) || LedgerSchema::hash($actual) !== LedgerSchema::hash($expected)))
        ) {
            throw new CorruptHistoryException();
        }
        if ($context !== null) {
            $accepted = $d['action'] === 'reconcile' ? $pub : array_find(
                $state['history'],
                static fn (array $r): bool =>
                    $r['operation_id'] === $context->correlation?->value && !$r['definition']['linked']
                    && $r['definition']['settlement_id'] === $id,
            );
            if (
                $accepted === null || $accepted['operation_id'] !== $context->correlation?->value ||
                $accepted['actor_id'] !== $context->actor?->value || $accepted['reason'] !== $context->reason ||
                (isset($ref['allocation']) && ($accepted['definition']['allocation']['claim_version'] ?? null)
                    !== $ref['link_version'])
            ) {
                throw new CorruptHistoryException();
            }
        }
        if ($current && ($state['active'][$id]['version'] ?? null) !== $ref['link_version']) {
            throw new ConcurrentModificationException();
        }
        return $j;
    }

    public function current(array $d): bool
    {
        if ($d['action'] !== 'reconcile') {
            return false;
        }
        try {
            $this->verify($d, current: true);
            return true;
        } catch (\InvalidArgumentException | ConcurrentModificationException) {
            return false;
        }
    }

    public function record(#[\SensitiveParameter] array $d, #[\SensitiveParameter] EventContext $context): void
    {
        $id = new EntityId($d['journal_id']);
        $state = $this->load($id);
        $linked = $d['action'] === 'reconcile';
        $ref = $d['existing_journal'];
        $settlement = SettlementSchema::id($d['source'])->value;
        if ($linked) {
            $prepared = $this->prepare($d, $id, isset($ref['allocation']));
            if (LedgerSchema::hash($prepared) !== LedgerSchema::hash($ref)) {
                throw new ConcurrentModificationException();
            }
        } elseif (($state['active'][$settlement]['version'] ?? null) !== $ref['link_version']) {
            throw new ConcurrentModificationException();
        }
        $expected = $state['version'];
        $definition = ['journal_id' => $id->value, 'journal_event_id' => $ref['event_id'],
            'settlement_id' => $settlement, 'linked' => $linked];
        if (isset($ref['allocation'])) {
            $definition['allocation'] = ['claim_version' => $ref['link_version'], 'lines' => $ref['allocation']];
        }
        $e = ProcessorJournalLinkWasRecorded::occur(
            $this->stream($id)->aggregateId,
            ['definition' => $definition, 'operation_id' => $context->correlation->value,
                'intent' => LedgerSchema::hash([$definition, $context->reason])],
            ['__aggregate_type' => 'processor_journal_link']
        )->withPlayhead($expected + 1);
        $this->history->append(
            $this->stream($id),
            DerivedIdentity::from($context->correlation, 'sis.processor_journal_link:' . $id->value),
            $expected,
            $context,
            [$e]
        );
    }
}
