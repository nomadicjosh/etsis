<?php

declare(strict_types=1);

namespace Domain\Finance\Service;

use Brick\Math\BigInteger;
use Codefy\Domain\EventSourcing\DomainEvent;
use Codefy\Domain\Metadata;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Enum\AccountingControlIssue;
use Domain\Finance\Exception\AccountingControlException;
use Domain\Finance\Event\AccountChargeWasCredited;
use Domain\Finance\Event\AccountEntryWasCorrected;
use Domain\Finance\Event\AccountEntryWasPosted;
use Domain\Finance\Event\AccountEntryWasReversed;
use Domain\Finance\Event\JournalWasPosted;
use Domain\Finance\Event\JournalWasReversed;
use Domain\Finance\Event\LedgerBookWasPublished;
use Domain\Finance\Event\LedgerPeriodWasRecorded;
use Domain\Finance\Journal;
use Domain\Finance\StudentAccount;
use Domain\Finance\LedgerLine;
use Domain\Finance\Repository\LedgerControlRepository;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\LedgerBookId;
use Domain\Finance\ValueObject\LedgerPeriodId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use DomainException;

use function Codefy\Framework\Helpers\trans;

/** Internal finance coordinator. Callers authorize commands and own the shared transaction. */
final readonly class LedgerControl
{
    public function __construct(
        public LedgerControlRepository $records,
        private HistoricalEventStore $history,
        private HistoricalEventEvidence $evidence,
        private \Domain\Aid\Service\PellAwardLedger $pellAwards,
        private \Domain\Aid\Service\PellCashPaymentLedger $pellCash,
    ) {
    }

    public function book(string $currency): ?array
    {
        $id = LedgerBookId::forCurrency($currency);
        $row = $this->records->book($currency);
        $stored = $this->history->latest(
            new StreamReference($id, "ledger_book"),
        );
        if ($stored === null && $row === null) {
            return null;
        }
        if (
            $stored === null ||
            $row === null ||
            $row["id"] !== (string) $id ||
            (int) $row["position"] !== $stored->event->playhead() ||
            !($stored->event instanceof LedgerBookWasPublished)
        ) {
            throw new CorruptHistoryException();
        }
        $this->validateDecision($stored);
        $definition = $stored->event->payload()["definition"];
        if ($definition["currency"] !== $currency) {
            throw new CorruptHistoryException();
        }
        return [
            "id" => (string) $id,
            "position" => $stored->event->playhead(),
            "event_id" => (string) $stored->event->eventId(),
            "definition" => $definition,
        ];
    }

    public function postedJournal(string $id): ?StoredEvent
    {
        $page = new HistoryReadBudget()->page($this->history, new StreamReference(new JournalId($id), 'journal'));
        $stored = $page->events[0] ?? null;
        if ($stored !== null && (!$stored->event instanceof JournalWasPosted || $stored->event->playhead() !== 1)) {
            throw new CorruptHistoryException();
        }
        return $stored;
    }

    public function sourceJournalIdentity(DomainEvent $event): ?JournalId
    {
        return isset($event->metadata()['pell_cash_receipt'])
        ? new \Domain\Aid\ValueObject\PellCashReceipt($event->metadata()['pell_cash_receipt'])->journalId()
        : null;
    }

    public function assertActive(array $book): void
    {
        if (($book['definition']['conversion']['status'] ?? 'active') !== 'active') {
            throw new AccountingControlException(AccountingControlIssue::ConversionPending);
        }
    }

    public function openingSnapshot(array $row, array $definition, HistoryReadBudget $budget): array
    {
        $id = new AccountId($row['id']);
        $stream = new StreamReference($id, 'student_account');
        $cursor = null;
        $events = [];
        $last = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            foreach ($page->events as $stored) {
                $events[] = $stored->event;
                $last = $stored;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($last === null) {
            throw new CorruptHistoryException();
        }
        if ((string) $this->history->latest($stream)?->event->eventId() !== (string) $last->event->eventId()) {
            throw new ConcurrentModificationException('An opening source changed. Review again.');
        }
        $account = StudentAccount::reconstituteFromEventStream(new \Codefy\Domain\EventSourcing\EventStream(
            $id,
            $events
        ));
        if (
            !$account instanceof StudentAccount || $account->playhead() !== $last->event->playhead()
            || $account->studentId()->value !== $row['student_id'] || $account->termId()->value !== $row['term_id']
            || $account->balance()->currency !== $definition['currency'] || $row['currency'] !== $definition['currency']
        ) {
            throw new CorruptHistoryException();
        }
        $this->records->verifyOpeningAccount($account, $events);
        if ((string) $this->history->latest($stream)?->event->eventId() !== (string) $last->event->eventId()) {
            throw new ConcurrentModificationException('An opening source changed. Review again.');
        }
        // Preserve explicit original receipt/invoice/aid counterparts. The conversion's
        // reviewed defaults supply a new basis only where no retained counterpart exists.
        $bases = [];
        foreach ($events as $event) {
            $budget->checkTime();
            $payload = $event->payload();
            if ($event instanceof AccountEntryWasPosted) {
                $mapped = $this->sourceLines($event, $definition) ?? throw new CorruptHistoryException();
                $bases[$payload['operation_id']] = $mapped['entry_basis'];
            } elseif ($event instanceof AccountEntryWasCorrected || $event instanceof AccountChargeWasCredited) {
                $prior = $bases[$payload['source_operation_id']] ?? throw new CorruptHistoryException();
                $bases[$payload['operation_id']] = [
                    'type' => $event instanceof AccountChargeWasCredited ? 'charge_credit' : $prior['type'],
                    'minor' => $payload['minor'], 'counterpart_id' => $prior['counterpart_id'],
                ];
            }
        }
        $entries = [];
        foreach ($account->entries() as $entry) {
            if ($entry['reversed'] || isset($entry['corrected_by_operation_id'])) {
                continue;
            }
            $basis = $bases[$entry['operation_id']] ?? throw new CorruptHistoryException();
            if ($basis['type'] !== $entry['type'] || $basis['minor'] !== $entry['minor']) {
                throw new CorruptHistoryException();
            }
            $entries[$entry['operation_id']] = $basis;
        }
        $conversion = $definition['conversion'];
        $result = ['book_id' => (string) LedgerBookId::forCurrency($definition['currency']),
            'account_id' => $row['id'], 'student_id' => $row['student_id'], 'term_id' => $row['term_id'],
            'currency' => $definition['currency'], 'account_position' => $account->playhead(),
            'source_event_id' => (string) $last->event->eventId(), 'balance_minor' => $account->balance()->minor,
            'entries' => $entries, 'receivable' => $definition['receivable'],
                'counterpart' => $conversion['counterpart'],
            'charge' => $definition['charge'], 'payment' => $definition['payment'], 'refund' => $definition['refund'],
            'posted_on' => $conversion['posted_on'], 'reference' => $conversion['reference'], 'journal_id' => null];
        // The caller gives a nonzero position its stable, reviewed journal identity.
        $budget->checkTime();
        return $result;
    }

    public function saveOpening(array $definition, EventContext $context): StoredEvent
    {
        \Domain\Finance\ValueObject\OpeningPosition::validate($definition);
        $operation = EntityId::generate();
        $stream = new StreamReference(new \Domain\Finance\ValueObject\LedgerOpeningId(
            $definition['account_id']
        ), 'ledger_opening');
        $event = \Domain\Finance\Event\LedgerOpeningWasRecorded::occur(
            $stream->aggregateId,
            ['definition' => $definition, 'operation_id' => $operation->value,
                'intent' => LedgerSchema::hash([$definition, $context->reason])],
            [Metadata::AGGREGATE_TYPE => $stream->type]
        )->withPlayhead(1);
        $this->history->append($stream, $operation, 0, $context, [$event]);
        $this->records->saveOpening(['id' => $definition['account_id'], 'book_id' => $definition['book_id'],
            'event_id' => (string) $event->eventId(), 'journal_id' => $definition['journal_id']]);
        return $this->evidence->recordedEvent(new EntityId((string) $event->eventId()));
    }

    public function opening(string $account): ?array
    {
        $row = $this->records->opening($account);
        $stored = $this->history->latest(new StreamReference(new \Domain\Finance\ValueObject\LedgerOpeningId(
            $account
        ), 'ledger_opening'));
        if ($row === null && $stored === null) {
            return null;
        }
        if ($row === null || $stored === null) {
            throw new CorruptHistoryException();
        }
        $this->validateOpening($stored);
        $d = $stored->event->payload()['definition'];
        if (
            $row['id'] !== $account || $d['account_id'] !== $account || $row['book_id'] !== $d['book_id']
            || $row['event_id'] !== (string) $stored->event->eventId() || $row['journal_id'] !== $d['journal_id']
        ) {
            throw new CorruptHistoryException();
        }
        return ['event_id' => $row['event_id'], 'definition' => $d];
    }

    private function validateOpening(StoredEvent $stored): void
    {
        $p = $stored->event->payload();
        if (
            !$stored->event instanceof \Domain\Finance\Event\LedgerOpeningWasRecorded ||
                $stored->event->playhead() !== 1 ||
            $stored->context->origin !== 'command' ||
            $stored->context->actor === null ||
                $stored->context->reason === null ||
            (string) $stored->event->aggregateId() !== $p['definition']['account_id'] ||
            !hash_equals($p['intent'], LedgerSchema::hash([$p['definition'], $stored->context->reason]))
        ) {
            throw new CorruptHistoryException();
        }
        \Domain\Finance\ValueObject\OpeningPosition::validate($p['definition']);
        $source = $this->evidence->recordedEvent(new EntityId($p['definition']['source_event_id']));
        if (
            !$source->event->aggregateId() instanceof AccountId
            || (string) $source->event->aggregateId() !== $p['definition']['account_id']
            || $source->event->playhead() !== $p['definition']['account_position']
        ) {
            throw new CorruptHistoryException();
        }
    }

    public function period(string $id): array
    {
        $stored = $this->history->latest(
            new StreamReference(new LedgerPeriodId($id), "ledger_period"),
        );
        $row = $this->records->period($id);
        if (
            $stored === null ||
            $row === null ||
            !($stored->event instanceof LedgerPeriodWasRecorded) ||
            (int) $row["position"] !== $stored->event->playhead()
        ) {
            throw new CorruptHistoryException();
        }
        $this->validateDecision($stored);
        $definition = $stored->event->payload()["definition"];
        $book =
        $this->book($definition["currency"]) ??
        throw new CorruptHistoryException();
        $reference = array_find(
            $book["definition"]["periods"],
            static fn(array $p): bool => $p["id"] === $id,
        );
        if (
            $reference === null ||
            $definition["book_id"] !== $book["id"] ||
            $row["book_id"] !== $definition["book_id"] ||
            $row["starts_on"] !== $definition["starts_on"] ||
            $row["ends_on"] !== $definition["ends_on"] ||
            $reference["starts_on"] !== $definition["starts_on"] ||
            $reference["ends_on"] !== $definition["ends_on"]
        ) {
            throw new CorruptHistoryException();
        }
        return [
            "id" => $id,
            "position" => $stored->event->playhead(),
            "definition" => $definition,
        ];
    }

    public function saveBook(
        string $id,
        array $definition,
        int $expected,
        EventContext $context,
        EntityId $operation,
    ): void {
        LedgerSchema::book($definition);
        $stream = new StreamReference(new LedgerBookId($id), "ledger_book");
        $event = LedgerBookWasPublished::occur(
            $stream->aggregateId,
            [
                "definition" => $definition,
                "operation_id" => $operation->value,
                "intent" => LedgerSchema::hash([$definition, $context->reason]),
            ],
            [Metadata::AGGREGATE_TYPE => $stream->type],
        )->withPlayhead($expected + 1);
        $this->history->append($stream, $operation, $expected, $context, [
            $event,
        ]);
        $this->records->saveBook(
            $id,
            $definition["currency"],
            $expected + 1,
            $expected,
        );
    }

    public function savePeriod(
        string $id,
        array $definition,
        int $expected,
        string $action,
        ?string $movement,
        EventContext $context,
        EntityId $operation,
    ): void {
        LedgerSchema::period($definition);
        $stream = new StreamReference(new LedgerPeriodId($id), "ledger_period");
        $event = LedgerPeriodWasRecorded::occur(
            $stream->aggregateId,
            [
                "definition" => $definition,
                "operation_id" => $operation->value,
                "intent" => LedgerSchema::hash([
                    $definition,
                    $action,
                    $movement,
                    $context->reason,
                ]),
                "action" => $action,
                "movement_event_id" => $movement,
            ],
            [Metadata::AGGREGATE_TYPE => $stream->type],
        )->withPlayhead($expected + 1);
        $this->history->append($stream, $operation, $expected, $context, [
            $event,
        ]);
        $this->records->savePeriod($id, $definition, $expected + 1, $expected);
    }

    public function validateDecision(StoredEvent $stored): void
    {
        $p = $stored->event->payload();
        $expected =
        $stored->event instanceof LedgerBookWasPublished
        ? [$p["definition"], $stored->context->reason]
        : [
                    $p["definition"],
                    $p["action"],
                    $p["movement_event_id"],
                    $stored->context->reason,
                ];
        if (
            $stored->context->origin !== "command" ||
            $stored->context->actor === null ||
            $stored->context->reason === null ||
            !hash_equals($p["intent"], LedgerSchema::hash($expected))
        ) {
            throw new CorruptHistoryException();
        }
    }

    public function accounting(
        string $currency,
        string $date,
        ?array $source = null,
    ): ?array {
        $this->records->lock();
        $book = $this->book($currency);
        if ($book === null) {
            return null;
        }
        if (($source['kind'] ?? null) !== 'opening_position') {
            $this->assertActive($book);
        }
        $match = array_find(
            $book["definition"]["periods"],
            static fn(array $p): bool => $p["starts_on"] <= $date &&
                $date <= $p["ends_on"],
        );
        if ($match === null) {
            throw new AccountingControlException(AccountingControlIssue::MissingPeriod);
        }
        $period = $this->period($match["id"]);
        if ($period["definition"]["closed"]) {
            throw new AccountingControlException(AccountingControlIssue::ClosedPeriod);
        }
        return [
            "book_id" => $book["id"],
            "period_id" => $period["id"],
            "configuration_event_id" => $book["event_id"],
            "source" => $source,
        ];
    }

    /** A current entry's original accepted counterpart, never today's replacement mapping. */
    public function sourceBasis(
        string $account,
        string $operation,
        string $currency,
    ): array {
        $journal = $this->records->sourceJournal($account, $operation);
        if ($journal === null) {
            $opening = $this->opening($account);
            $basis = $opening['definition']['entries'][$operation] ?? null;
            if ($opening === null || $opening['definition']['currency'] !== $currency || $basis === null) {
                throw new CorruptHistoryException();
            }
            return $basis;
        }
        $stored = $this->history->latest(
            new StreamReference(new JournalId($journal), "journal"),
        );
        $source =
        $stored?->event->metadata()["ledger_accounting"]["source"] ?? null;
        if (
            $stored === null ||
            !($stored->event instanceof JournalWasPosted) ||
            $stored->event->payload()["currency"] !== $currency ||
            $source === null ||
            $source["account_id"] !== $account ||
            $source["entry_operation"] !== $operation ||
            $source["entry_basis"] === null
        ) {
            throw new CorruptHistoryException();
        }
        return $source["entry_basis"];
    }

    /** @return array{lines:list<LedgerLine>,entry_operation:?string,entry_basis:?array}|null */
    public function sourceLines(
        DomainEvent $event,
        array $definition,
        ?int $started = null,
    ): ?array {
        $p = $event->payload();
        $account = (string) $event->aggregateId();
        $currency = $definition["currency"];
        $receivable = $definition["receivable"]["id"];
        $parts = [];
        $basis = null;
        $operation = null;
        if ($event instanceof AccountEntryWasPosted) {
            if ($p["currency"] !== $currency) {
                throw new CorruptHistoryException();
            }
            $target = match ($p["type"]) {
                "charge" => $definition["charge_sources"][
                $event->metadata()["charge_source"] ?? ""
                ] ?? $definition["charge"],
                "payment" => $definition["payment_methods"][
                $event->metadata()["payment_details"]["method"] ?? ""
                ] ?? $definition["payment"],
                "refund" => $definition["refund"],
                default => throw new CorruptHistoryException(),
            };
            if (isset($event->metadata()['gateway_receipt'])) {
                $receipt = new \Domain\Finance\ValueObject\GatewayReceipt($event->metadata()['gateway_receipt']);
                $target = $receipt->values()['asset'];
                if ($p['type'] !== 'payment' || $target['currency'] !== $currency || $target['id'] === $receivable) {
                    throw new CorruptHistoryException();
                }
            }
            if (isset($event->metadata()['aid_receipt'])) {
                $target = $this->aidSource($event, $definition);
            }
            if (isset($event->metadata()['pell_receipt'])) {
                $target = $this->pellSource($event, $definition);
            }
            if (isset($event->metadata()['pell_cash_receipt'])) {
                $cashAction = $this->pellCashAction($event, $definition);
                $target = $cashAction['asset'];
                $programCredits = $cashAction['credit_allocations'] ?? [];
            }
            if (isset($event->metadata()['invoice_charge'])) {
                $invoice = new \Domain\Tuition\ValueObject\InvoiceCharge($event->metadata()['invoice_charge']);
                $i = $invoice->values();
                $source = $this->evidence->recordedEvent(new EntityId($i['event_id']));
                $invoiceEvent = $source->event;
                $details = $invoiceEvent->payload()['details'] ?? [];
                $line = array_find(
                    $details['lines'] ?? [],
                    static fn(array $l): bool => $l['key'] === $i['line']['key']
                );
                $posting = $this->evidence->recordedEvent(new EntityId((string) $event->eventId()));
                if (
                    !$invoiceEvent instanceof \Domain\Tuition\Event\TuitionBillActionWasRecorded
                    || ($invoiceEvent->payload()['action'] ?? null) !== 'invoice'
                    || (string) $invoiceEvent->aggregateId() !== $i['bill_id']
                    || $details['invoice_id'] !== $i['invoice_id'] || $details['account_id'] !== $account
                    || $details['reference'] !== $i['reference'] || $details['currency'] !== $currency
                    || LedgerSchema::hash($line) !== LedgerSchema::hash($i['line'])
                    || $source->context->describe() !== $posting->context->describe()
                    || $p['type'] !== 'charge' || $i['currency'] !== $currency || $i['line']['minor'] !== $p['minor']
                    || $i['line']['account']['id'] === $receivable
                ) {
                    throw new CorruptHistoryException();
                }
                $target = $i['line']['account'];
            }
            $basis = [
                "type" => $p["type"],
                "minor" => $p["minor"],
                "counterpart_id" => $target["id"],
            ];
            $parts[] = [$basis, 1];
            $operation = $p["operation_id"];
        } elseif (
            $event instanceof AccountChargeWasCredited ||
            $event instanceof AccountEntryWasCorrected
        ) {
            if (($refund = $event->metaParam('tuition_refund_credit', null)) !== null) {
                $source = $this->evidence->recordedEvent(new EntityId($refund['event_id']));
                $payload = $source->event->payload();
                $posting = $this->evidence->recordedEvent(new EntityId((string) $event->eventId()));
                $line = array_find($payload['details']['lines'] ?? [], static fn(array $l): bool =>
                    $l['source_id'] === $refund['source_id'] && $l['minor'] === $refund['minor']);
                if (
                    !$source->event instanceof \Domain\Tuition\Event\TuitionBillActionWasRecorded
                    || ($payload['action'] ?? null) !== 'refund_decided' || $payload['details']['action'] !== 'approve'
                    || (string) $source->event->aggregateId() !== $refund['bill_id']
                    || $payload['details']['case_id'] !== $refund['case_id']
                    || $payload['details']['enrollment_id'] !== $refund['enrollment_id'] || $line === null
                    || $source->context != $posting->context
                ) {
                    throw new CorruptHistoryException();
                }
            }
            $old = $this->sourceBasis(
                $account,
                $p["source_operation_id"],
                $currency,
            );
            if (
                $p["currency"] !== $currency ||
                ($event instanceof AccountChargeWasCredited &&
                    $old["type"] !== "charge")
            ) {
                throw new CorruptHistoryException();
            }
            $basis = [
                "type" =>
                    $event instanceof AccountChargeWasCredited
                        ? "charge_credit"
                        : $old["type"],
                "minor" => $p["minor"],
                "counterpart_id" => $old["counterpart_id"],
            ];
            if ($event instanceof AccountEntryWasCorrected) {
                $parts[] = [$old, -1];
            }
            $parts[] = [$basis, 1];
            $operation = $p["operation_id"];
        } elseif ($event instanceof AccountEntryWasReversed) {
            $ids = [
                $p["operation_id"],
                ...$event->metadata()["reversed_credit_ids"] ?? [],
            ];
            if (
                count($ids) > 2000 ||
                count(array_unique($ids)) !== count($ids)
            ) {
                throw new CorruptHistoryException();
            }
            $original = $this->sourceBasis(
                $account,
                $p["operation_id"],
                $currency,
            );
            if (isset($event->metadata()['aid_return'])) {
                $target = $this->aidSource($event, $definition, $original);
                if ($original['counterpart_id'] !== $target['id']) {
                    throw new CorruptHistoryException();
                }
            }
            $parts[] = [$original, -1];
            if (count($ids) > 1) {
                $started ??= hrtime(true);
                $remaining = max(
                    1,
                    3000 - (int) ((hrtime(true) - $started) / 1_000_000),
                );
                $budget = new HistoryReadBudget(
                    maximumEvents: 2000,
                    maximumBytes: 8388608,
                    maximumMilliseconds: $remaining,
                );
                $events = [];
                $cursor = null;
                do {
                    $page = $budget->page(
                        $this->history,
                        new StreamReference(
                            new AccountId($account),
                            "student_account",
                        ),
                        $cursor,
                    );
                    foreach ($page->events as $stored) {
                        if ($stored->event->playhead() > $event->playhead()) {
                            break;
                        }
                        $events[] = $stored->event;
                    }
                    $cursor = $page->nextCursor;
                } while (
                    $cursor !== null &&
                    count($events) < $event->playhead()
                );
                if (
                    count($events) !== $event->playhead() ||
                    (string) $events[array_key_last($events)]->eventId() !==
                        (string) $event->eventId()
                ) {
                    throw new CorruptHistoryException();
                }
                $state = StudentAccount::reconstituteFromEventStream(
                    new \Codefy\Domain\EventSourcing\EventStream(
                        new AccountId($account),
                        $events,
                    ),
                );
                $credit = 0;
                foreach (array_slice($ids, 1) as $id) {
                    $entry =
                    $state->entry(new EntityId($id)) ??
                    throw new CorruptHistoryException();
                    if (
                        $entry["type"] !== "charge_credit" ||
                        $entry["source_operation_id"] !== $p["operation_id"]
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $credit += $entry["minor"];
                }
                $parts[] = [
                    [
                        "type" => "charge_credit",
                        "minor" => $credit,
                        "counterpart_id" => $original["counterpart_id"],
                    ],
                    -1,
                ];
            }
        } else {
            return null;
        }
        $lines = [];
        foreach ($parts as [$part, $direction]) {
            $amount =
            EntryType::from($part["type"])->balanceSign() *
            $part["minor"] *
            $direction;
            $lines[] = new LedgerLine(
                new EntityId($receivable),
                new Money($amount, $currency),
            );
            $lines[] = new LedgerLine(
                new EntityId($part["counterpart_id"]),
                new Money(-$amount, $currency),
            );
        }
        // Retain the Pell credit reduction and actual G5 cash return, including offsetting liabilities.
        foreach ($programCredits ?? [] as $r) {
            $lines[] = new LedgerLine(new EntityId($r['counterpart']['id']), new Money(-$r['amount_minor'], $currency));
            $lines[] = new LedgerLine(new EntityId($r['counterpart']['id']), new Money($r['amount_minor'], $currency));
        }
        return [
            "lines" => $lines,
            "entry_operation" => $operation,
            "entry_basis" => $basis,
        ];
    }

    /** Internal paired source verification; the caller establishes current student/financial authority. */
    public function verifyPellReturnBankJournal(
        #[\SensitiveParameter] array $cash,
        #[\SensitiveParameter] array $item
    ): void {
        $a = $item['action'];
        if (!in_array($a['kind'], ['return_bank_recovered', 'return_bank_retry'], true)) {
            throw new CorruptHistoryException();
        }
        $page = new HistoryReadBudget(maximumEvents: 2, maximumBytes: 131072, maximumMilliseconds: 2000)
            ->page($this->history, new StreamReference(new JournalId($a['journal_id']), 'journal'));
        $stored = $page->events[0] ?? throw new CorruptHistoryException();
        $source = $this->evidence->recordedEvent(new EntityId($item['event_id']));
        $configuration = $this->evidence->recordedEvent(new EntityId($a['accounting']['book_event_id']));
        if (
            $page->throughVersion !== 1 || count($page->events) !== 1 ||
            !$stored->event instanceof JournalWasPosted || $stored->event->playhead() !== 1 ||
            !$source->event instanceof \Domain\Aid\Event\PellCashPaymentWasRecorded ||
            !$configuration->event instanceof LedgerBookWasPublished ||
            (string) $source->event->aggregateId() !== $cash['id'] || $a['payment_id'] !== $cash['id'] ||
            (string) $stored->event->aggregateId() !== $a['journal_id'] ||
            (string) $configuration->event->aggregateId() !== $a['accounting']['book_id'] ||
            $configuration->event->playhead() !== $a['accounting']['book_position'] ||
            LedgerSchema::hash($source->event->payload()['action']) !== LedgerSchema::hash($a) ||
            $stored->context->describe() !== $source->context->describe()
        ) {
            throw new CorruptHistoryException();
        }
        $this->validateDecision($configuration);
        $book = $configuration->event->payload()['definition'];
        $period = array_find($book['periods'], static fn(array $p): bool => $p['id'] === $a['accounting']['period_id']);
        $lines = [];
        foreach (\Domain\Aid\ValueObject\PellReturnBankRules::lines($a) as $line) {
            if ($line->accountId->value === $book['receivable']['id']) {
                throw new CorruptHistoryException();
            }
            $lines[] = ['account_id' => $line->accountId->value, 'minor' => $line->amount->minor];
        }
        $expected = ['reference' => \Domain\Aid\ValueObject\PellReturnBankRules::journalReference($a),
            'posted_on' => $a['posted_on'], 'currency' => 'USD', 'lines' => $lines,
            'actor_id' => $source->context->actor?->value];
        if (
            $book['currency'] !== 'USD' || $period === null ||
            $a['posted_on'] < $period['starts_on'] || $a['posted_on'] > $period['ends_on'] ||
            LedgerSchema::hash($stored->event->payload()) !== LedgerSchema::hash($expected) ||
            LedgerSchema::hash($stored->event->metadata()['ledger_accounting'] ?? null) !== LedgerSchema::hash(
                \Domain\Aid\ValueObject\PellReturnBankRules::accounting($a, $item['event_id'])
            )
        ) {
            throw new CorruptHistoryException();
        }
    }

    public function journalMovement(
        Journal $journal,
        DomainEvent $event,
        EventContext $context,
    ): void {
        $this->records->lock();
        $book = $this->book($journal->currency());
        if ($book === null) {
            return;
        }
        $accounting =
        $journal->accounting() ?? throw new CorruptHistoryException();
        $period = $this->period($accounting["period_id"]);
        if (
            $period["definition"]["closed"] ||
            $accounting["book_id"] !== $book["id"] ||
            $journal->postedOn() < $period["definition"]["starts_on"] ||
            $journal->postedOn() > $period["definition"]["ends_on"]
        ) {
            throw new DomainException(
                "This journal cannot change the selected accounting period.",
            );
        }
        $stored = $this->evidence->recordedEvent(
            new EntityId((string) $event->eventId()),
        );
        $net = $this->verifyMovement(
            $journal,
            $stored,
            $book["definition"]["receivable"]["id"],
        );
        $d = $period["definition"];
        $d["movement_count"]++;
        $d["digest"] = LedgerSchema::movement(
            $d["digest"],
            $d["movement_count"],
            (string) $event->eventId(),
        );
        $d["ar_net"] = (string) BigInteger::of($d["ar_net"])->plus($net);
        $this->savePeriod(
            $period["id"],
            $d,
            $period["position"],
            "movement",
            (string) $event->eventId(),
            $context,
            EntityId::generate(),
        );
        $source =
        $event instanceof JournalWasPosted ? $accounting["source"] : null;
        $this->records->addMovement([
            "id" => EntityId::generate()->value,
            "period_id" => $period["id"],
            "journal_id" => (string) $journal->aggregateId(),
            "event_id" => (string) $event->eventId(),
            "ordinal" => $d["movement_count"],
            "account_id" => $source["account_id"] ?? null,
            "entry_operation" => $source["entry_operation"] ?? null,
        ]);
    }

    public function verifyMovement(
        Journal $journal,
        StoredEvent $stored,
        string $receivable,
        ?int $started = null,
    ): int {
        $event = $stored->event;
        $accounting =
        $journal->accounting() ?? throw new CorruptHistoryException();
        if (
            (string) $event->aggregateId() !==
                (string) $journal->aggregateId() ||
            !(
                $event instanceof JournalWasPosted ||
                $event instanceof JournalWasReversed
            )
        ) {
            throw new CorruptHistoryException();
        }
        $net = 0;
        foreach ($journal->lines() as $line) {
            if ($line->accountId->value === $receivable) {
                $net += $line->amount->minor;
            }
        }
        $source = $accounting["source"];
        if ($source === null) {
            if (
                $net !== 0 ||
                array_any(
                    $journal->lines(),
                    static fn(LedgerLine $l): bool => $l->accountId->value ===
                        $receivable,
                )
            ) {
                throw new AccountingControlException(AccountingControlIssue::ManualReceivable);
            }
            return 0;
        }
        if (!($event instanceof JournalWasPosted)) {
            throw new DomainException(
                trans('Reconcile the protected source action instead of reversing its automatic journal.'),
            );
        }
        $configuration = $this->evidence->recordedEvent(
            new EntityId($accounting["configuration_event_id"]),
        );
        $sourceEvent = $this->evidence->recordedEvent(
            new EntityId($source["event_id"]),
        );
        if (($source['kind'] ?? null) === 'opening_position') {
            $d = $sourceEvent->event->payload()['definition'] ?? null;
            if (
                !$sourceEvent->event instanceof \Domain\Finance\Event\LedgerOpeningWasRecorded
                || !$configuration->event instanceof LedgerBookWasPublished
                || (string) $sourceEvent->event->aggregateId() !== $source['account_id']
                || (string) $configuration->event->aggregateId() !== $accounting['book_id']
                || $d['book_id'] !== $accounting['book_id'] || $d['account_id'] !== $source['account_id']
                || $d['journal_id'] !== (string) $journal->aggregateId()
                || $d['currency'] !== $journal->currency() || $d['posted_on'] !== $journal->postedOn()
                || $stored->context->describe() !== $sourceEvent->context->describe()
                || $net !== $d['balance_minor']
            ) {
                throw new CorruptHistoryException();
            }
            $this->validateOpening($sourceEvent);
            $this->validateDecision($configuration);
            $definition = $configuration->event->payload()['definition'];
            $conversion = $definition['conversion'] ?? throw new CorruptHistoryException();
            $period = array_find($definition['periods'], static fn(
                array $p): bool => $p['id'] === $accounting['period_id']);
            if (
                $conversion['status'] !== 'pending' || $conversion['period_id'] !== $accounting['period_id']
                || $conversion['posted_on'] !== $d['posted_on'] || $conversion['reference'] !== $d['reference']
                || $period === null || $d['posted_on'] < $period['starts_on'] || $d['posted_on'] > $period['ends_on']
            ) {
                throw new CorruptHistoryException();
            }
            foreach (['receivable', 'charge', 'payment', 'refund'] as $key) {
                if ($d[$key] !== $definition[$key]) {
                    throw new CorruptHistoryException();
                }
            }
            if ($d['counterpart'] !== $conversion['counterpart']) {
                throw new CorruptHistoryException();
            }
            $facts = static fn(array $lines): array => array_map(static fn(LedgerLine $line): array =>
                [$line->accountId->value, $line->amount->minor], $lines);
            if ($facts($journal->lines()) !== $facts(\Domain\Finance\ValueObject\OpeningPosition::lines($d))) {
                throw new CorruptHistoryException();
            }
            return $net;
        }
        if (($source['kind'] ?? null) === 'pell_return_bank') {
            $cash = $this->pellCash->load(new EntityId($source['payment_id'])) ?? throw new CorruptHistoryException();
            $parent = $this->pellAwards->load(new EntityId($cash['state']['payment']['award_id']))
            ?? throw new CorruptHistoryException();
            $this->pellCash->forAward($parent);
            $item = array_find($cash['history'], static fn(array $h): bool => $h['event_id'] === $source['event_id'])
            ?? throw new CorruptHistoryException();
            $a = $item['action'];
            if (
                !in_array($a['kind'], ['return_bank_recovered', 'return_bank_retry'], true) || $net !== 0 ||
                (string) $journal->aggregateId() !== $a['journal_id']
            ) {
                throw new CorruptHistoryException();
            }
            foreach ($cash['history'] as $prior) {
                if (
                    $prior['version'] <= $item['version'] &&
                    in_array($prior['action']['kind'], ['return_bank_recovered', 'return_bank_retry'], true)
                ) {
                    $this->verifyPellReturnBankJournal($cash, $prior);
                }
            }
            $facts = static fn(array $lines): array => array_map(static fn(LedgerLine $l): array =>
                ['account_id' => $l->accountId->value, 'minor' => $l->amount->minor], $lines);
            if (
                LedgerSchema::hash($facts($journal->lines())) !== LedgerSchema::hash(
                    $facts(\Domain\Aid\ValueObject\PellReturnBankRules::lines($a))
                )
            ) {
                throw new CorruptHistoryException();
            }
            return 0;
        }
        if (($source['kind'] ?? null) === 'processor_settlement') {
            $d = $sourceEvent->event->payload()['definition'] ?? null;
            if (
                !$configuration->event instanceof LedgerBookWasPublished
                || !$sourceEvent->event instanceof \Domain\Payments\Event\ProcessorSettlementWasRecorded
                || (string) $configuration->event->aggregateId() !== $accounting['book_id']
                || (string) $sourceEvent->event->aggregateId() !== $source['settlement_id']
                || $d['journal_id'] !== (string) $journal->aggregateId()
                || $d['posted_on'] !== $journal->postedOn() || $d['source']['currency'] !== $journal->currency()
                || $stored->context->describe() !== $sourceEvent->context->describe() || $net !== 0
                || array_any($journal->lines(), static fn(LedgerLine $l): bool => $l->accountId->value === $receivable)
            ) {
                throw new CorruptHistoryException();
            }
            $this->validateDecision($configuration);
            $ref = array_find(
                $configuration->event->payload()['definition']['periods'],
                static fn(array $r): bool => $r['id'] === $accounting['period_id']
            );
            if ($ref === null || $journal->postedOn() < $ref['starts_on'] || $journal->postedOn() > $ref['ends_on']) {
                throw new CorruptHistoryException();
            }
            if ($d['action'] === 'correct') {
                $original = $this->evidence->recordedEvent(new EntityId($d['reverses']));
                $prior = $original->event->payload()['definition'];
                if (
                    !$original->event instanceof \Domain\Payments\Event\ProcessorSettlementWasRecorded
                    || (string) $original->event->aggregateId() !== $source['settlement_id']
                    || $prior['action'] !== 'reconcile'
                ) {
                    throw new CorruptHistoryException();
                }
                $copy = $d;
                foreach (['posted_on', 'journal_id', 'action', 'reverses'] as $key) {
                    unset($prior[$key], $copy[$key]);
                }
                if (LedgerSchema::hash($prior) !== LedgerSchema::hash($copy)) {
                    throw new CorruptHistoryException();
                }
            }
            $facts = static fn(array $lines): array => array_map(static fn(LedgerLine $l): array =>
                [$l->accountId->value, $l->amount->minor, $l->amount->currency], $lines);
            if ($facts(\Domain\Payments\ValueObject\SettlementSchema::lines($d)) !== $facts($journal->lines())) {
                throw new CorruptHistoryException();
            }
            return 0;
        }
        $fee = ($source['kind'] ?? null) === 'service_fee';
        $definition = $configuration->event->payload()["definition"] ?? null;
        if (
            !($configuration->event instanceof LedgerBookWasPublished) ||
            (string) $configuration->event->aggregateId() !==
                $accounting["book_id"] ||
            (string) $sourceEvent->event->aggregateId() !==
                ($fee ? $source['fee_id'] : $source['account_id']) ||
            $stored->context->describe() !==
                $sourceEvent->context->describe() ||
            $sourceEvent->context->effectiveAt === null
        ) {
            throw new CorruptHistoryException();
        }
        $this->validateDecision($configuration);
        $periodReference = array_find($definition['periods'], static fn (array $p): bool =>
            $p['id'] === $accounting['period_id']);
        if (
            $periodReference === null || $journal->currency() !== $definition['currency'] ||
            $journal->postedOn() < $periodReference['starts_on'] ||
            $journal->postedOn() > $periodReference['ends_on']
        ) {
            throw new CorruptHistoryException();
        }
        $expected = $fee ? ['lines' => $this->feeLines($sourceEvent)]
        : ($this->sourceLines($sourceEvent->event, $definition, $started) ?? throw new CorruptHistoryException());
        $identity = $this->sourceJournalIdentity($sourceEvent->event);
        if ($identity !== null && (string) $journal->aggregateId() !== (string) $identity) {
            throw new CorruptHistoryException();
        }
        $facts = static fn(array $lines): array => array_map(
            static fn(LedgerLine $l): array => [
                $l->accountId->value,
                $l->amount->minor,
                $l->amount->currency,
            ],
            $lines,
        );
        if (
            (!$fee && (LedgerSchema::hash($expected["entry_basis"]) !==
                LedgerSchema::hash($source["entry_basis"]) ||
            $expected["entry_operation"] !== $source["entry_operation"])) ||
            ($fee && $net !== 0) ||
            $facts($expected["lines"]) !== $facts($journal->lines())
        ) {
            throw new CorruptHistoryException();
        }
        return $net;
    }

    private function pellCashAction(DomainEvent $event, array $book): array
    {
        $receipt = new \Domain\Aid\ValueObject\PellCashReceipt($event->metadata()['pell_cash_receipt']);
        $f = $receipt->facts;
        $cash = $this->pellCash->load(new EntityId($f['payment_id'])) ?? throw new CorruptHistoryException();
        $p = $cash['state']['payment'];
        $parent = $this->pellAwards->load(new EntityId($p['award_id'])) ?? throw new CorruptHistoryException();
        $this->pellCash->forAward($parent);
        $item = array_find($cash['history'], static fn(array $h): bool => $h['event_id'] === $f['event_id'])
        ?? throw new CorruptHistoryException();
        $a = $item['action'];
        if (!in_array($a['kind'], ['pay', 'restore', 'void_check', 'return_program'], true)) {
            throw new CorruptHistoryException();
        }
        $source = $this->evidence->recordedEvent(new EntityId($f['event_id']));
        $posting = $this->evidence->recordedEvent(new EntityId((string) $event->eventId()));
        $stream = new StreamReference(new AccountId($f['account_id']), 'student_account');
        $opening = $this->history->page($stream, limit: 1)->events[0] ?? throw new CorruptHistoryException();
        $period = array_find($parent['definition']['periods'], static fn(array $row): bool =>
            $row['source']['id'] === $p['source_id']);
        $expected = \Domain\Aid\ValueObject\PellCashReceipt::fromAction($p, $a, $item['event_id']);
        if (
            !$source->event instanceof \Domain\Aid\Event\PellCashPaymentWasRecorded ||
            !$opening->event instanceof \Domain\Finance\Event\StudentAccountWasOpened ||
            (string) $event->aggregateId() !== $p['account_id'] ||
            (string) $source->event->aggregateId() !== $f['payment_id'] ||
            $source->context->describe() !== $posting->context->describe() ||
            $opening->event->payload()['student_id'] !== $p['student_id'] || $period === null ||
            $opening->event->payload()['term_id'] !== $period['source']['period_id'] ||
            $a['cash_input']['period_id'] !== $period['source']['period_id'] ||
            $a['cash_input']['first_day'] !== $period['source']['starts_on'] ||
            $event->playhead() !== $a['account_position'] + 1 ||
            $event->payload()['type'] !== $receipt->type()->value ||
            $book['currency'] !== 'USD' || $a['asset']['id'] === $book['receivable']['id'] ||
            LedgerSchema::hash($f) !== LedgerSchema::hash($expected->facts)
        ) {
            throw new CorruptHistoryException();
        }
        $configuration = $this->evidence->recordedEvent(new EntityId($a['accounting']['book_event_id']));
        if (
            !$configuration->event instanceof LedgerBookWasPublished ||
            (string) $configuration->event->aggregateId() !== $a['accounting']['book_id'] ||
            $configuration->event->playhead() !== $a['accounting']['book_position'] ||
            LedgerSchema::hash($configuration->event->payload()['definition']) !== LedgerSchema::hash($book) ||
            $a['posted_on'] !== $posting->context->effectiveAt
                ->setTimezone(new \DateTimeZone($a['accounting']['timezone']))->format('Y-m-d')
        ) {
            throw new CorruptHistoryException();
        }
        return $a;
    }

    private function pellSource(DomainEvent $event, array $book): array
    {
        $receipt = new \Domain\Aid\ValueObject\PellReceipt($event->metadata()['pell_receipt']);
        $f = $receipt->facts;
        $source = $this->evidence->recordedEvent(new EntityId($f['event_id']));
        $posting = $this->evidence->recordedEvent(new EntityId((string) $event->eventId()));
        $award = $this->pellAwards->load(new EntityId($f['award_id'])) ?? throw new CorruptHistoryException();
        $position = array_find($award['history'], static fn(array $h): bool => $h['event_id'] === $f['event_id']);
        $d = $position['definition'] ?? [];
        $actions = $d['financial_actions'] ?? [];
        $action = $actions === [] ? null : $actions[count($actions) - 1];
        $period = array_find($d['periods'] ?? [], static fn(array $p): bool => $p['source']['id'] === $f['source_id']);
        $opening = $this->history->page(
            new StreamReference(new AccountId($f['account_id']), 'student_account'),
            limit: 1
        )->events[0] ?? throw new CorruptHistoryException();
        if (
            !$source->event instanceof \Domain\Aid\Event\PellAwardWasRecorded || $position === null ||
            $position['kind'] !== 'disburse' || $action === null || $period === null ||
            !$opening->event instanceof \Domain\Finance\Event\StudentAccountWasOpened ||
            $opening->event->payload()['student_id'] !== $d['student_id'] ||
            $opening->event->payload()['term_id'] !== $period['source']['period_id'] ||
            $source->context->describe() !== $posting->context->describe() ||
            (string) $source->event->aggregateId() !== $f['award_id'] ||
            (string) $event->aggregateId() !== $action['account_id'] ||
            $event->playhead() !== $action['account_position'] + 1 ||
            $event->payload()['type'] !== 'payment' || $book['currency'] !== 'USD' ||
            $f['counterpart']['id'] === $book['receivable']['id'] ||
            LedgerSchema::hash($f) !== LedgerSchema::hash([
                'award_id' => $f['award_id'], 'event_id' => $f['event_id'], 'action_id' => $action['id'],
                'source_id' => $action['source_id'], 'account_id' => $action['account_id'],
                'minor' => $action['amount_minor'], 'currency' => 'USD', 'counterpart' => $action['counterpart'],
                'posted_on' => $action['posted_on'],
            ])
        ) {
            throw new CorruptHistoryException();
        }
        $configuration = $this->evidence->recordedEvent(new EntityId($action['accounting']['book_event_id']));
        if (
            !$configuration->event instanceof LedgerBookWasPublished ||
            (string) $configuration->event->aggregateId() !== $action['accounting']['book_id'] ||
            $configuration->event->playhead() !== $action['accounting']['book_position'] ||
            LedgerSchema::hash($configuration->event->payload()['definition']) !== LedgerSchema::hash($book) ||
            $action['posted_on'] !== $posting->context->effectiveAt
                ->setTimezone(new \DateTimeZone($action['accounting']['timezone']))->format('Y-m-d')
        ) {
            throw new CorruptHistoryException();
        }
        return $action['counterpart'];
    }

    private function aidSource(DomainEvent $event, array $book, ?array $original = null): array
    {
        $return = $original !== null;
        $facts = $event->metadata()['aid_receipt'] ?? null;
        $source = $this->evidence->recordedEvent(new EntityId($return
            ? $event->metadata()['aid_return'] : $facts['event_id']));
        $posting = $this->evidence->recordedEvent(new EntityId((string) $event->eventId()));
        $d = $source->event->payload()['definition'] ?? [];
        $package = new EntityId((string) $source->event->aggregateId());
        $line = array_find($d['lines'] ?? [], static fn(array $line): bool =>
            \Domain\Aid\ValueObject\AidReceipt::forFund($package, new EntityId($line['fund_id']))->value
                === $event->payload()['operation_id']);
        if (
            !$source->event instanceof \Domain\Aid\Event\AidPackageWasRecorded || $line === null ||
            $d['status'] !== ($return ? 'returned' : 'disbursed') ||
            $d['account_id'] !== (string) $event->aggregateId() || $d['currency'] !== $book['currency'] ||
            $line['fund']['liability']['id'] === $book['receivable']['id'] ||
            $source->context->describe() !== $posting->context->describe() ||
            $d[$return ? 'return' : 'disbursement']['posted_on'] !==
                $posting->context->effectiveAt?->setTimezone(new \DateTimeZone($book['timezone']))->format('Y-m-d')
        ) {
            throw new CorruptHistoryException();
        }
        $fund = $this->evidence->recordedEvent(new EntityId($line['fund_event_id']));
        if (
            !$fund->event instanceof \Domain\Aid\Event\AidFundWasPublished ||
            (string) $fund->event->aggregateId() !== $line['fund_id'] ||
            $fund->event->playhead() !== $line['fund_version'] ||
            LedgerSchema::hash($fund->event->payload()['definition']) !== LedgerSchema::hash($line['fund'])
        ) {
            throw new CorruptHistoryException();
        }
        if ($return) {
            $paid = $this->evidence->recordedEvent(new EntityId($d['return']['event_id']));
            $paidDefinition = $paid->event->payload()['definition'] ?? [];
            $expected = $d;
            $expected['status'] = 'disbursed';
            $expected['return'] = null;
            if (
                !$paid->event instanceof \Domain\Aid\Event\AidPackageWasRecorded ||
                (string) $paid->event->aggregateId() !== $package->value || $original['type'] !== 'payment' ||
                $original['minor'] !== $line['minor'] ||
                LedgerSchema::hash($paidDefinition) !== LedgerSchema::hash($expected)
            ) {
                throw new CorruptHistoryException();
            }
        } elseif (
            LedgerSchema::hash($facts) !== LedgerSchema::hash([
            'package_id' => $package->value, 'event_id' => (string) $source->event->eventId(),
            'fund_id' => $line['fund_id'], 'minor' => $line['minor'], 'currency' => $d['currency'],
            'liability' => $line['fund']['liability']]) || $event->payload()['minor'] !== $line['minor']
        ) {
            throw new CorruptHistoryException();
        }
        return $line['fund']['liability'];
    }

    private function feeLines(StoredEvent $source): array
    {
        if (!$source->event instanceof \Domain\ServiceFee\Event\ServiceFeeDecisionWasRecorded) {
            throw new CorruptHistoryException();
        }
        $root = \Domain\ServiceFee\ServiceFee::root($source->event->aggregateId());
        $budget = new HistoryReadBudget();
        $cursor = null;
        do {
            $page = $budget->page($this->history, new StreamReference($root->aggregateId(), 'service_fee'), $cursor);
            foreach ($page->events as $stored) {
                $before = $root->state();
                $root->accept($stored);
                if ($stored->event->eventId()->equals($source->event->eventId())) {
                    $after = $root->state();
                    $snapshot = $after['assessment']['accounting'] ?? throw new CorruptHistoryException();
                    $configuration = $this->evidence->recordedEvent(new EntityId($snapshot['configuration_event_id']));
                    if (
                        !$configuration->event instanceof LedgerBookWasPublished
                        || (string) $configuration->event->aggregateId()
                            !== (string) LedgerBookId::forCurrency($after['assessment']['policy']['currency'])
                        || ($configuration->event->payload()['definition']['service_fees'] ?? null)
                            !== $snapshot['definition']
                        || $configuration->event->payload()['definition']['currency']
                            !== $after['assessment']['policy']['currency']
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $this->validateDecision($configuration);
                    return \Domain\ServiceFee\ValueObject\FeeAccounting::lines(
                        $before,
                        $after,
                        $stored->event->payload()
                    );
                }
                if ($stored->event->playhead() >= $source->event->playhead()) {
                    throw new CorruptHistoryException();
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        throw new CorruptHistoryException();
    }
}
