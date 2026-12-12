<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Brick\Math\BigInteger;
use Codefy\Domain\EventSourcing\EventStream;
use Domain\Finance\Event\JournalWasPosted;
use Domain\Finance\Event\JournalWasReversed;
use Domain\Finance\Event\LedgerBookWasPublished;
use Domain\Finance\Event\LedgerPeriodWasRecorded;
use Domain\Finance\Journal;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\LedgerBookId;
use Domain\Finance\ValueObject\LedgerPeriodId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Payments\Service\StatementCertificationLedger;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlLedgerControlRepository;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlLedgerIndexRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private HistoricalEventEvidence $events,
        private LedgerControl $control,
        private StatementCertificationLedger $certifications,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(string $scope, string $value, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000 || ($apply && $scope === 'certification')) {
            throw new InvalidArgumentException();
        }
        $stream = match ($scope) {
            'book' => new StreamReference(LedgerBookId::forCurrency($value), 'ledger_book'),
            'period' => new StreamReference(new LedgerPeriodId($value), 'ledger_period'),
            'certification' => $this->certifications->stream(new EntityId($value)),
            default => throw new InvalidArgumentException(),
        };
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 8_388_608, maximumMilliseconds: 5000);

        return $this->transactions->run(function () use ($scope, $value, $apply, $stream, $window, $budget): string {
            if ($apply) {
                $this->control->records->lock();
            }
            $id = (string) $stream->aggregateId;
            $table = match ($scope) {
                'book' => 'sis_gl_books',
                'period' => 'sis_gl_periods',
                default => null,
            };
            $before = $table === null ? null : $this->evidence->row($table, $id);
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $id,
            ], 1);
            if ($heads === []) {
                if ($before !== null || ($scope === 'book' && $this->control->records->book($value) !== null)) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }

            $receipts = $anchors = $plans = [];
            if ($scope === 'certification') {
                $anchor = $this->evidence->anchor($stream);
                $anchors[] = [$stream, $anchor];
                $certification = $this->certifications->load(new EntityId($value), $budget);
                if (($certification['version'] ?? null) !== (int) $anchor['version']) {
                    throw new CorruptHistoryException();
                }
                foreach ($certification['history'] as $decision) {
                    $operation = $decision['operation_id'];
                    if (isset($receipts[$operation])) {
                        throw new CorruptHistoryException();
                    }
                    $receipts[$operation] = ['stream' => $anchor['id'], 'count' => 1];
                }
            } else {
                $definitions = $this->decisions($stream, $budget, $receipts, $anchors);
                $latest = $definitions[array_key_last($definitions)];
                if ($scope === 'book') {
                    $route = $this->control->records->book($value);
                    if ($route !== null && $route['id'] !== $id) {
                        throw new CorruptHistoryException();
                    }
                    $wanted = ['id' => $id, 'currency' => $value, 'position' => count($definitions)];
                } else {
                    $d = $latest->event->payload()['definition'];
                    $wanted = ['id' => $id, 'book_id' => $d['book_id'], 'starts_on' => $d['starts_on'],
                        'ends_on' => $d['ends_on'], 'position' => count($definitions)];
                }
                $plans[] = [$table => ['before' => $before, 'wanted' => $wanted]];
                if ($scope === 'period') {
                    array_push($plans, ...$this->movements($id, $definitions, $budget, $receipts, $anchors));
                }
            }

            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = false;
            foreach ($plans as $plan) {
                $changed = $repair->changed($plan) || $changed;
                if ($apply) {
                    $repair->apply($plan);
                }
            }
            foreach ($anchors as [$source, $anchor]) {
                if ($this->evidence->anchor($source) !== $anchor) {
                    throw new ConcurrentModificationException();
                }
            }
            foreach ($plans as $plan) {
                $target = array_key_first($plan);
                $item = $plan[$target];
                $after = $this->evidence->row($target, $item['wanted']['id']);
                if ($apply ? $repair->changed([$target => ['before' => $after] + $item]) : $after !== $item['before']) {
                    throw new ConcurrentModificationException();
                }
            }
            if (
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function decisions(
        StreamReference $stream,
        HistoryReadBudget $budget,
        array &$receipts,
        array &$anchors,
    ): array {
        $anchors[] = [$stream, $anchor = $this->evidence->anchor($stream)];
        $book = $stream->type === 'ledger_book';
        $cursor = null;
        $items = [];
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $payload = $event->payload();
                if (
                    ($book ? !$event instanceof LedgerBookWasPublished : !$event instanceof LedgerPeriodWasRecorded) ||
                    $event->playhead() !== count($items) + 1 ||
                    $stored->operation?->value !== $payload['operation_id'] ||
                    ($book && (string) LedgerBookId::forCurrency($payload['definition']['currency'])
                        !== (string) $stream->aggregateId)
                ) {
                    throw new CorruptHistoryException();
                }
                $this->control->validateDecision($stored);
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                $items[] = $stored;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($items === [] || count($items) !== (int) $anchor['version']) {
            throw new CorruptHistoryException();
        }
        return $items;
    }

    private function movements(
        string $id,
        array $decisions,
        HistoryReadBudget $budget,
        array &$receipts,
        array &$anchors,
    ): array {
        $opening = $decisions[0]->event->payload();
        $expected = $opening['definition'];
        if (
            $opening['action'] !== 'open' || $expected['closed'] ||
            $expected['movement_count'] !== 0 || $expected['digest'] !== LedgerSchema::ZERO ||
            $expected['ar_net'] !== '0'
        ) {
            throw new CorruptHistoryException();
        }
        $bookStream = new StreamReference(LedgerBookId::forCurrency($expected['currency']), 'ledger_book');
        $bookHistory = $this->decisions($bookStream, $budget, $receipts, $anchors);
        $book = $bookHistory[array_key_last($bookHistory)]->event->payload()['definition'];
        $reference = ['id' => $id, 'starts_on' => $expected['starts_on'], 'ends_on' => $expected['ends_on']];
        if (
            $expected['book_id'] !== (string) $bookStream->aggregateId ||
            !array_any(
                $book['periods'],
                static fn (array $item): bool => LedgerSchema::hash($item) === LedgerSchema::hash($reference),
            )
        ) {
            throw new CorruptHistoryException();
        }

        $existing = array_column(
            $this->sql->rows('sis_gl_movements', ['period_id' => $id], count($decisions)),
            null,
            'id',
        );
        $plans = [];
        $started = hrtime(true);
        foreach (array_slice($decisions, 1) as $decision) {
            $payload = $decision->event->payload();
            $action = $payload['action'];
            if ($action === 'movement' && !$expected['closed']) {
                $movement = $this->movement($id, $decision, $expected, $book, $budget, $started);
                $expected['movement_count']++;
                $expected['digest'] = LedgerSchema::movement(
                    $expected['digest'],
                    $expected['movement_count'],
                    $movement['event_id'],
                );
                $expected['ar_net'] = (string) BigInteger::of($expected['ar_net'])->plus($movement['net']);
                unset($movement['net']);
                $plans[] = $this->movementPlan($movement, $existing);
            } elseif (in_array($action, ['close', 'reopen'], true) && $expected['closed'] === ($action === 'reopen')) {
                $expected['closed'] = !$expected['closed'];
            } else {
                throw new CorruptHistoryException();
            }
            if (LedgerSchema::hash($payload['definition']) !== LedgerSchema::hash($expected)) {
                throw new CorruptHistoryException();
            }
        }
        if ($existing !== []) {
            throw new CorruptHistoryException();
        }
        return $plans;
    }

    private function movement(
        string $period,
        StoredEvent $decision,
        array $periodDefinition,
        array $book,
        HistoryReadBudget $budget,
        int $started,
    ): array {
        $eventId = $decision->event->payload()['movement_event_id'];
        $stored = $this->events->recordedEvent(new EntityId($eventId));
        if ($decision->context->describe() !== $stored->context->describe()) {
            throw new CorruptHistoryException();
        }
        $journalId = new JournalId((string) $stored->event->aggregateId());
        $page = $budget->page($this->history, new StreamReference($journalId, 'journal'));
        $posted = $page->events[0]->event ?? null;
        if (
            $page->nextCursor !== null || !($posted instanceof JournalWasPosted) || $posted->playhead() !== 1 ||
            !in_array($page->throughVersion, [1, 2], true) || count($page->events) !== $page->throughVersion ||
            ($page->throughVersion === 2 && !($page->events[1]->event instanceof JournalWasReversed)) ||
            !array_any($page->events, static fn (StoredEvent $e): bool => (string) $e->event->eventId() === $eventId)
        ) {
            throw new CorruptHistoryException();
        }
        if ($stored->event instanceof JournalWasReversed) {
            $this->events->recordedEvent(new EntityId((string) $posted->eventId()));
        }
        $journal = Journal::reconstituteFromEventStream(new EventStream(
            $journalId,
            array_map(static fn ($event) => $event->event, $page->events),
        ));
        $header = $this->evidence->row('sis_journals', (string) $journalId);
        $accounting = $journal->accounting();
        if (
            ($accounting['period_id'] ?? null) !== $period || $accounting['book_id'] !== $periodDefinition['book_id'] ||
            $journal->currency() !== $periodDefinition['currency'] ||
            $journal->postedOn() < $periodDefinition['starts_on'] ||
            $journal->postedOn() > $periodDefinition['ends_on'] ||
            ($header['reference'] ?? null) !== $journal->reference() || $header['currency'] !== $journal->currency() ||
            $header['posted_on'] !== $journal->postedOn()
        ) {
            throw new CorruptHistoryException();
        }
        $source = $stored->event instanceof JournalWasPosted ? $accounting['source'] : null;
        return [
            'period_id' => $period, 'journal_id' => (string) $journalId, 'event_id' => $eventId,
            'ordinal' => $periodDefinition['movement_count'] + 1, 'account_id' => $source['account_id'] ?? null,
            'entry_operation' => $source['entry_operation'] ?? null,
            'net' => $this->control->verifyMovement($journal, $stored, $book['receivable']['id'], $started),
        ];
    }

    private function movementPlan(array $wanted, array &$existing): array
    {
        $table = 'sis_gl_movements';
        $before = $this->sql->rows($table, ['event_id' => $wanted['event_id']], 1)[0] ?? null;
        // Require the authoritative event identity for an existing row. An unexplained occupant needs separate review.
        if ($before !== null && !isset($existing[$before['id']])) {
            throw new CorruptHistoryException();
        }
        $id = $before['id'] ?? DerivedIdentity::from(new EntityId($wanted['event_id']), 'sis.gl_movement')->value;
        $wanted['id'] = $id;
        $wanted['source_key'] = SqlLedgerControlRepository::movementSourceKey($wanted);
        $routes = [
            ['period_id' => $wanted['period_id'], 'ordinal' => $wanted['ordinal']],
            ['source_key' => $wanted['source_key']],
        ];
        foreach ($routes as $route) {
            $other = $this->sql->rows($table, $route, 1)[0] ?? null;
            if ($other !== null && $other['id'] !== $id) {
                throw new CorruptHistoryException();
            }
        }
        unset($existing[$id]);
        return [$table => ['before' => $before, 'wanted' => $wanted]];
    }
}
