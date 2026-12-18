<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Codefy\Domain\EventSourcing\EventStream;
use Domain\Finance\Event\JournalWasPosted;
use Domain\Finance\Event\JournalWasReversed;
use Domain\Finance\Journal;
use Domain\Finance\Repository\LedgerControlRepository;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Payments\Service\SettlementLedger;
use Domain\Payments\ValueObject\ProcessorJournalLinkId;
use Domain\Payments\ValueObject\SettlementSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\FinancialEventWriter;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlSettlementJournalRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private SettlementLedger $settlements,
        private LedgerControlRepository $control,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $id, bool $settlement, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $table = $settlement ? 'sis_processor_settlements' : 'sis_journals';
        $stream = $settlement ? $this->settlements->stream($id) : self::journalStream($id);
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);

        return $this->transactions->run(function () use ($id, $settlement, $apply, $window, $table, $stream, $budget) {
            if ($apply) {
                $this->control->lock();
            }
            $before = $this->evidence->row($table, $id->value);
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $id->value,
            ], 1);
            if ($heads === []) {
                if ($before !== null) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }

            $receipts = $sources = $accounts = [];
            if ($settlement) {
                $wanted = $this->settlement($id, $stream, $budget, $receipts, $sources, $accounts);
            } else {
                [$journal] = $this->journal($id, $budget, $receipts, $sources, $accounts);
                $wanted = ['id' => $id->value, 'reference' => $journal->reference(),
                    'currency' => $journal->currency(), 'posted_on' => $journal->postedOn()];
            }

            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $plan = [$table => ['before' => $before, 'wanted' => $wanted]];
            $changed = $repair->changed($plan);
            if ($apply && $changed) {
                $repair->apply($plan);
            }
            foreach ($sources as [$source, $anchor]) {
                if ($this->evidence->anchor($source) !== $anchor) {
                    throw new ConcurrentModificationException();
                }
            }
            foreach ($accounts as $account => $row) {
                if ($this->evidence->row('sis_ledger_accounts', $account) !== $row) {
                    throw new ConcurrentModificationException();
                }
            }
            $after = $this->evidence->row($table, $id->value);
            $projectionChanged = $apply
            ? $repair->changed([$table => ['before' => $after, 'wanted' => $wanted]])
            : $after !== $before;
            if (
                $projectionChanged || $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private static function journalStream(EntityId $id): StreamReference
    {
        return new StreamReference(new JournalId($id->value), 'journal');
    }

    private function journal(
        EntityId $id,
        HistoryReadBudget $budget,
        array &$receipts,
        array &$sources,
        array &$accounts,
    ): array {
        $stream = self::journalStream($id);
        $sources[] = [$stream, $anchor = $this->evidence->anchor($stream)];
        $page = $budget->page($this->history, $stream);
        if (
            $page->throughVersion !== (int) $anchor['version'] ||
            $page->nextCursor !== null || !in_array($page->throughVersion, [1, 2], true) ||
            count($page->events) !== $page->throughVersion
        ) {
            throw new CorruptHistoryException();
        }
        $events = [];
        foreach ($page->events as $offset => $stored) {
            $event = $stored->event;
            if (
                $event->playhead() !== $offset + 1 ||
                ($offset === 0 ? !$event instanceof JournalWasPosted : !$event instanceof JournalWasReversed) ||
                !FinancialEventWriter::recordedBy($stored, $stream, $page->events[$offset - 1] ?? null) ||
                $stored->context->origin !== 'command' || $stored->context->reason === null ||
                $stored->context->actor?->value !== $event->payload()['actor_id']
            ) {
                throw new CorruptHistoryException();
            }
            $events[] = $event;
            self::registerReceipt($receipts, $stored, $anchor['id']);
        }
        $journal = Journal::reconstituteFromEventStream(new EventStream($stream->aggregateId, $events));
        foreach ($journal->lines() as $line) {
            $account = $line->accountId->value;
            $accounts[$account] ??= $this->evidence->row('sis_ledger_accounts', $account);
            if (($accounts[$account]['currency'] ?? null) !== $journal->currency()) {
                throw new CorruptHistoryException();
            }
        }
        return [$journal, $page->events[0]];
    }

    private function settlement(
        EntityId $id,
        StreamReference $stream,
        HistoryReadBudget $budget,
        array &$receipts,
        array &$sources,
        array &$accounts,
    ): array {
        $sources[] = [$stream, $anchor = $this->evidence->anchor($stream)];
        $head = null;
        $items = $this->settlements->history(
            $id,
            $budget,
            function (StoredEvent $stored) use (
                $id,
                $anchor,
                $budget,
                &$receipts,
                &$sources,
                &$accounts,
                &$head,
            ): void {
                $payload = $stored->event->payload();
                $definition = $payload['definition'];
                if (
                    $stored->operation?->value !== $payload['operation_id'] ||
                    $stored->context->reason === null
                ) {
                    throw new CorruptHistoryException();
                }
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                if ($definition['journal_id'] !== null) {
                    $journalId = new EntityId($definition['journal_id']);
                    [$journal, $posted] = $this->journal($journalId, $budget, $receipts, $sources, $accounts);
                    if (isset($definition['existing_journal'])) {
                        $link = new StreamReference(
                            new ProcessorJournalLinkId($journalId->value),
                            'processor_journal_link',
                        );
                        $sources[] = [$link, $linkAnchor = $this->evidence->anchor($link)];
                        $this->settlements->links()->verify(
                            $definition,
                            $budget,
                            context: $stored->context,
                            verifyLink: static function (StoredEvent $event) use (
                                &$receipts,
                                $linkAnchor,
                                $journalId,
                            ): void {
                                $operation = DerivedIdentity::from(
                                    $event->context->correlation,
                                    'sis.processor_journal_link:' . $journalId->value,
                                );
                                if ($event->operation?->value !== $operation->value) {
                                    throw new CorruptHistoryException();
                                }
                                self::registerReceipt($receipts, $event, $linkAnchor['id']);
                            },
                        );
                    } else {
                        $this->verifyPostedSettlement($id, $stored, $journal, $posted);
                    }
                }
                $head = $stored;
            },
        );
        if ($head === null || count($items) !== (int) $anchor['version']) {
            throw new CorruptHistoryException();
        }
        $d = $head->event->payload()['definition'];
        return [
            'id' => $id->value, 'version' => (int) $anchor['version'],
            'event_id' => (string) $head->event->eventId(), 'source_hash' => LedgerSchema::hash($d),
            'currency' => $d['source']['currency'], 'kind' => $d['source']['kind'],
            'state' => $d['action'], 'journal_id' => $d['journal_id'],
        ];
    }

    private static function registerReceipt(array &$receipts, StoredEvent $event, string $stream): void
    {
        $operation = $event->operation?->value ?? throw new CorruptHistoryException();
        if (($receipts[$operation]['stream'] ?? null) !== $stream) {
            SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $stream);
        }
    }

    private function verifyPostedSettlement(
        EntityId $id,
        StoredEvent $decision,
        Journal $journal,
        StoredEvent $post,
    ): void {
        $d = $decision->event->payload()['definition'];
        $expected = array_map(static fn ($line): array => [
            'account_id' => $line->accountId->value, 'minor' => $line->amount->minor,
        ], SettlementSchema::lines($d));
        if (
            $journal->reference() !== 'SETTLE-' . $d['journal_id'] ||
            $journal->postedOn() !== $d['posted_on'] || $journal->currency() !== $d['source']['currency'] ||
            $post->event->payload()['lines'] !== $expected ||
            $post->context->describe() !== $decision->context->describe() ||
            LedgerSchema::hash($journal->accounting()['source'] ?? []) !== LedgerSchema::hash([
                'kind' => 'processor_settlement', 'settlement_id' => $id->value,
                'event_id' => (string) $decision->event->eventId(),
            ])
        ) {
            throw new CorruptHistoryException();
        }
    }
}
