<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Codefy\Domain\EventSourcing\EventStream;
use Domain\Access\Repository\AccessRepository;
use Domain\Aid\Service\AidLedger;
use Domain\Aid\ValueObject\AidReceipt;
use Domain\Finance\Event\AccountEntryWasPosted;
use Domain\Finance\Event\AccountEntryWasReversed;
use Domain\Finance\Event\JournalWasPosted;
use Domain\Finance\Event\LedgerBookWasPublished;
use Domain\Finance\Journal;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlInstitutionalAidRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private HistoricalEventEvidence $events,
        private AidLedger $aid,
        private AccessRepository $roles,
        private RegistrationRepository $registration,
        private LedgerControl $control,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $id, bool $package, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $kind = $package ? 'packages' : 'funds';
        $table = $package ? 'sis_aid_packages' : 'sis_aid_funds';
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);

        return $this->transactions->run(function () use (
            $id,
            $kind,
            $table,
            $package,
            $apply,
            $window,
            $budget,
        ): string {
            if ($apply) {
                $this->roles->lock();
            }
            $before = $this->evidence->row($table, $id->value);
            $stream = $this->aid->stream($kind, $id);
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $id->value,
            ], 1);
            if ($heads === []) {
                if ($before !== null) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }
            $sources = $receipts = [];
            $items = $this->replay($kind, $id, $budget, $sources, $receipts);
            $latest = $items[array_key_last($items)];
            $d = $latest['definition'];
            $identity = $package ? $this->identity($d) : $this->liability($d);
            if ($apply) {
                if ($package) {
                    $this->registration->lockPerson(new EntityId($identity[1]['person_id']));
                    $this->registration->lockStudent(new EntityId($d['student_id']));
                }
                $this->control->records->lock();
            }
            if ($package) {
                $this->verifyPackage($id, $items, $budget, $sources, $receipts);
            }

            $wanted = ['id' => $id->value] + AidLedger::header($kind, $d, $latest['version'], $latest['event_id']);
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $plan = [$table => ['before' => $before, 'wanted' => $wanted]];
            $changed = $repair->changed($plan);
            if ($apply && $changed) {
                $repair->apply($plan);
            }
            foreach ($sources as [$source, $head]) {
                if ($this->evidence->anchor($source) !== $head) {
                    throw new ConcurrentModificationException();
                }
            }
            $after = $this->evidence->row($table, $id->value);
            $projectionChanged = $apply
            ? $repair->changed([$table => ['before' => $after, 'wanted' => $wanted]])
            : $after !== $before;
            if (
                $projectionChanged || ($package ? $this->identity($d) : $this->liability($d)) !== $identity ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function replay(
        string $kind,
        EntityId $id,
        HistoryReadBudget $budget,
        array &$sources,
        array &$receipts,
    ): array {
        $stream = $this->aid->stream($kind, $id);
        $sources[] = [$stream, $anchor = $this->evidence->anchor($stream)];
        $items = [];
        $prior = $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                $item = $this->aid->verified($kind, $id, $stored) + ['operation_id' => $stored->operation->value];
                if ($item['version'] !== count($items) + 1 || $item['version'] > ($kind === 'funds' ? 64 : 4)) {
                    throw new CorruptHistoryException();
                }
                if ($kind === 'packages') {
                    AidLedger::transition($prior, $item);
                } elseif ($prior !== null && $prior['definition']['currency'] !== $item['definition']['currency']) {
                    throw new CorruptHistoryException();
                }
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                $items[] = $item;
                $prior = $item;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($items === [] || count($items) !== (int) $anchor['version']) {
            throw new CorruptHistoryException();
        }
        return $items;
    }

    private function verifyPackage(
        EntityId $package,
        array $items,
        HistoryReadBudget $budget,
        array &$sources,
        array &$receipts,
    ): void {
        $definition = $items[0]['definition'];
        $expected = [];
        foreach ($definition['lines'] as $line) {
            $fund = $this->replay('funds', new EntityId($line['fund_id']), $budget, $sources, $receipts);
            $origin = $fund[$line['fund_version'] - 1] ?? null;
            if (
                ($origin['event_id'] ?? null) !== $line['fund_event_id'] ||
                !$origin['definition']['active'] ||
                LedgerSchema::hash($origin['definition']) !== LedgerSchema::hash($line['fund'])
            ) {
                throw new CorruptHistoryException();
            }
            $operation = AidReceipt::forFund($package, new EntityId($line['fund_id']))->value;
            foreach ($items as $item) {
                $status = $item['definition']['status'];
                if (in_array($status, ['disbursed', 'returned'], true)) {
                    $expected[$operation][$status] = $item;
                }
            }
        }
        if ($expected === []) {
            return;
        }
        $stream = new StreamReference(new AccountId($definition['account_id']), 'student_account');
        $sources[] = [$stream, $anchor = $this->evidence->anchor($stream)];
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $status = match (true) {
                    $event instanceof AccountEntryWasPosted => 'disbursed',
                    $event instanceof AccountEntryWasReversed => 'returned',
                    default => null,
                };
                if ($status === null) {
                    continue;
                }
                $operation = $event->payload()['operation_id'];
                if (!isset($expected[$operation][$status])) {
                    continue;
                }
                $accepted = $expected[$operation][$status];
                $linked = $status === 'disbursed'
                ? ($event->metadata()['aid_receipt']['event_id'] ?? null)
                : ($event->metadata()['aid_return'] ?? null);
                if (
                    $linked !== $accepted['event_id'] ||
                    $stored->context->correlation?->value !== $accepted['operation_id']
                ) {
                    throw new CorruptHistoryException();
                }
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                $this->verifyJournal($stored, $budget, $sources, $receipts);
                unset($expected[$operation][$status]);
                if ($expected[$operation] === []) {
                    unset($expected[$operation]);
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($expected !== []) {
            throw new CorruptHistoryException();
        }
    }

    private function verifyJournal(
        StoredEvent $posting,
        HistoryReadBudget $budget,
        array &$sources,
        array &$receipts,
    ): void {
        $eventId = (string) $posting->event->eventId();
        $rows = $this->sql->rows('sis_journals', ['reference' => 'SA.' . $eventId], 2);
        if (count($rows) !== 1) {
            throw new CorruptHistoryException();
        }
        $id = new JournalId($rows[0]['id']);
        $stream = new StreamReference($id, 'journal');
        $sources[] = [$stream, $anchor = $this->evidence->anchor($stream)];
        $page = $budget->page($this->history, $stream);
        $recorded = $page->events[0] ?? null;
        $accounting = $recorded?->event->metadata()['ledger_accounting'] ?? null;
        if (
            $page->throughVersion !== 1 || (int) $anchor['version'] !== 1 || $page->nextCursor !== null ||
            !$recorded?->event instanceof JournalWasPosted ||
            ($accounting['source']['event_id'] ?? null) !== $eventId
        ) {
            throw new CorruptHistoryException();
        }
        $journal = Journal::reconstituteFromEventStream(new EventStream($id, [$recorded->event]));
        if (
            $journal->reference() !== $rows[0]['reference'] || $journal->postedOn() !== $rows[0]['posted_on'] ||
            $journal->currency() !== $rows[0]['currency']
        ) {
            throw new CorruptHistoryException();
        }
        $book = $this->events->recordedEvent(new EntityId($accounting['configuration_event_id']));
        if (!$book->event instanceof LedgerBookWasPublished) {
            throw new CorruptHistoryException();
        }
        $this->control->verifyMovement($journal, $recorded, $book->event->payload()['definition']['receivable']['id']);
        SqlProjectionRecoveryEvidence::registerReceipt($receipts, $recorded, $anchor['id']);
    }

    private function identity(array $d): array
    {
        $account = $this->evidence->row('sis_student_accounts', $d['account_id']);
        $student = $this->evidence->row('sis_students', $d['student_id']);
        if (
            ($account['student_id'] ?? null) !== $d['student_id'] ||
            $account['term_id'] !== $d['term_id'] || $account['currency'] !== $d['currency'] ||
            $student === null ||
            $this->evidence->row('sis_persons', $student['person_id']) === null ||
            $this->evidence->row('sis_terms', $d['term_id']) === null
        ) {
            throw new CorruptHistoryException();
        }
        return [$account, $student];
    }

    private function liability(array $d): array
    {
        $row = $this->evidence->row('sis_ledger_accounts', $d['liability']['id']);
        if (($row['kind'] ?? null) !== 'liability' || $row['currency'] !== $d['currency']) {
            throw new CorruptHistoryException();
        }
        return $row;
    }
}
