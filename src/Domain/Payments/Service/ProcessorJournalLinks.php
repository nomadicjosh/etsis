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
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\ValueObject\DerivedIdentity;

use function Codefy\Framework\Helpers\trans;

/** Internal journal/source reader and exclusive association ledger; callers authorize and own transactions. */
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
        $items = [];
        $cursor = null;
        $prior = null;
        do {
            $page = $budget->page($this->history, $this->stream($journal), $cursor);
            foreach ($page->events as $stored) {
                $e = $stored->event;
                $p = $e->payload();
                $d = $p['definition'];
                $c = $stored->context;
                $n = count($items) + 1;
                if (
                    !($e instanceof ProcessorJournalLinkWasRecorded) || $e->playhead() !== $n || $n > 64 ||
                    (string) $e->aggregateId() !== $journal->value || $d['journal_id'] !== $journal->value ||
                    $d['linked'] !== ($n % 2 === 1) || $c->actor === null || $c->origin !== 'command' ||
                    $c->reason === null || $c->correlation?->value !== $p['operation_id'] ||
                    $p['intent'] !== LedgerSchema::hash([$d, $c->reason]) ||
                    ($prior !== null && ($prior['journal_event_id'] !== $d['journal_event_id'] ||
                        (!$d['linked'] && $prior['settlement_id'] !== $d['settlement_id'])))
                ) {
                    throw new CorruptHistoryException();
                }
                $items[] = ['version' => $n, 'definition' => $d, 'event_id' => (string) $e->eventId(),
                    'operation_id' => $p['operation_id'], 'actor_id' => $c->actor->value, 'reason' => $c->reason];
                $prior = $d;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return ['version' => count($items), 'definition' => $prior, 'history' => $items];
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

    public function prepare(#[\SensitiveParameter] array $d, EntityId $journal): array
    {
        $budget = StatementAccountingSources::budget();
        $j = $this->journal($journal, $budget);
        $state = $this->load($journal, $budget);
        if (
            !$j['eligible'] || ($state['definition']['linked'] ?? false) || $state['version'] >= 64 ||
            $j['currency'] !== $d['source']['currency'] || $j['posted_on'] !== $d['posted_on'] ||
            $d['journal_id'] === null
        ) {
            throw new \InvalidArgumentException(trans(
                'Choose an available matching manual journal with known accounting history.'
            ));
        }
        $this->compareLines($d, $j);
        return ['event_id' => $j['event_id'], 'link_version' => $state['version'] + 1, 'reference' => $j['reference']];
    }

    private function compareLines(#[\SensitiveParameter] array $d, #[\SensitiveParameter] array $j): void
    {
        $expected = array_map(
            static fn($l): array => ['account_id' => $l->accountId->value, 'minor' => $l->amount->minor],
            SettlementSchema::lines(array_replace($d, ['action' => 'reconcile']))
        );
        $actual = $j['lines'];
        $sort = static fn(array $a, array $b): int => strcmp($a['account_id'], $b['account_id']);
        usort($expected, $sort);
        usort($actual, $sort);
        if (LedgerSchema::hash($expected) !== LedgerSchema::hash($actual)) {
            throw new \InvalidArgumentException(trans(
                'The original journal lines must exactly match this provider item and its ' .
                'accounts.'
            ));
        }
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
        if ($context !== null) {
            $accepted = $state['history'][$ref['link_version'] - ($d['action'] === 'reconcile' ? 1 : 0)] ??
            throw new CorruptHistoryException();
            if (
                $accepted['operation_id'] !== $context->correlation?->value ||
                $accepted['actor_id'] !== $context->actor?->value || $accepted['reason'] !== $context->reason ||
                $accepted['definition']['settlement_id'] !== SettlementSchema::id($d['source'])->value ||
                $accepted['definition']['linked'] !== ($d['action'] === 'reconcile')
            ) {
                throw new CorruptHistoryException();
            }
        }
        if ($current && !$j['eligible']) {
            throw new \InvalidArgumentException(trans('The associated manual journal is no longer active.'));
        }
        if (
            !$j['eligible'] || $j['event_id'] !== $ref['event_id'] || $j['reference'] !== $ref['reference'] ||
            $link['settlement_id'] !== SettlementSchema::id($d['source'])->value || !$link['linked'] ||
            $link['journal_event_id'] !== $ref['event_id'] || $j['currency'] !== $d['source']['currency'] ||
            ($d['action'] === 'reconcile' && $j['posted_on'] !== $d['posted_on'])
        ) {
            throw new CorruptHistoryException();
        }
        $this->compareLines($d, $j);
        if ($current && ($state['version'] !== $ref['link_version'] || !$state['definition']['linked'])) {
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
        $expected = $d['existing_journal']['link_version'] - ($linked ? 1 : 0);
        if (
            $state['version'] !== $expected || ($state['definition']['linked'] ?? false) === $linked ||
            (!$linked && $state['definition']['settlement_id'] !== SettlementSchema::id($d['source'])->value)
        ) {
            throw new ConcurrentModificationException();
        }
        $definition = ['journal_id' => $id->value, 'journal_event_id' => $d['existing_journal']['event_id'],
            'settlement_id' => SettlementSchema::id($d['source'])->value, 'linked' => $linked];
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
