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
use Domain\Finance\ValueObject\AccountSource;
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
        public ExternalSourceLedger $sources,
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
        $source = AccountSource::recorded($event->metadata());
        return $source === null ? null : ($source->kind() ?? throw new CorruptHistoryException())
            ->journalIdentity($source->facts);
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
            $external = AccountSource::recorded($event->metadata());
            if ($external !== null) {
                // Fee credits belong to the core fee context; other sources to their installed context.
                $placement = match ($external->key) {
                    \Domain\ServiceFee\ValueObject\FeeCredit::KEY => $this->feeCredit($event, $external, $definition),
                    \Domain\Finance\ValueObject\BalanceForward::KEY =>
                    $this->balanceForward($event, $external, $definition),
                    default => $this->sources->posting($event, $external, $definition),
                };
                if ($placement->counterpart['id'] === $receivable) {
                    throw new CorruptHistoryException();
                }
                $target = $placement->counterpart;
                $offsets = $placement->offsets;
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
            foreach (AccountSource::RETURN_KEYS as $returnKey) {
                if (isset($event->metadata()[$returnKey])) {
                    // Fee credit corrections belong to the core fee context; other returns to their context.
                    if ($returnKey === 'service_fee_correction') {
                        $offsets = $this->feeCreditReversal($event, $definition, $original);
                        continue;
                    }
                    $target = $this->sources->reversal($event, $returnKey, $definition, $original);
                    if ($original['counterpart_id'] !== $target['id']) {
                        throw new CorruptHistoryException();
                    }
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
        // Paired offsets the originating context retains in the same journal, such as reduced grant credit.
        foreach ($offsets ?? [] as $line) {
            if ($line->amount->currency !== $currency || $line->accountId->value === $receivable) {
                throw new CorruptHistoryException();
            }
            $lines[] = $line;
        }
        return [
            "lines" => $lines,
            "entry_operation" => $operation,
            "entry_basis" => $basis,
        ];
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
        $financeKinds = [null, 'opening_position', 'processor_settlement', 'service_fee'];
        if (!in_array($source['kind'] ?? null, $financeKinds, true)) {
            return $this->sources->journal($source, $journal, $stored, $net, $this);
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

    private function feeLines(StoredEvent $source): array
    {
        [$before, $after, $payload] = $this->feeDecision($source);
        return \Domain\ServiceFee\ValueObject\FeeAccounting::lines($before, $after, $payload);
    }

    /**
     * Verifies a balance brought forward against the import verification that accepted it. It posts against the
     * opening balance account recorded with the import or, for a balance accepted before accounting began, the
     * opening counterpart of the currency's opening-position conversion.
     */
    private function balanceForward(
        DomainEvent $event,
        #[\SensitiveParameter] AccountSource $source,
        array $definition,
    ): \Domain\Finance\ValueObject\SourcePostingTarget {
        $f = new \Domain\Finance\ValueObject\BalanceForward($source->facts)->facts;
        $decision = $this->evidence->recordedEvent(new EntityId($f['event_id']));
        $d = $decision->event->payload();
        $p = $event->payload();
        if (
            !$decision->event instanceof \Domain\Import\Event\ImportedOpeningBalanceWasVerified
            || (string) $decision->event->aggregateId() !== $f['record_id']
            || ($d['account_id'] ?? null) !== $f['account_id'] || ($d['operation_id'] ?? null) !== $f['operation_id']
            || $f['account_id'] !== (string) $event->aggregateId() || $p['operation_id'] !== $f['operation_id']
            || $p['type'] !== $f['type'] || $p['minor'] !== $f['minor'] || $p['currency'] !== $f['currency']
            || abs((int) ($d['facts']['amount_minor'] ?? 0)) !== $f['minor']
            || ($d['facts']['counterpart_id'] ?? null) !== $f['counterpart_id']
            || $definition['currency'] !== $f['currency']
        ) {
            throw new CorruptHistoryException();
        }
        $id = $f['counterpart_id'] ?? ($definition['conversion']['counterpart']['id'] ?? null);
        $row = $id === null ? [] : $this->records->account($id);
        if (
            $id === null || ($row['currency'] ?? null) !== $f['currency'] || $id === $definition['receivable']['id']
            || !in_array($row['kind'] ?? null, ['asset', 'equity'], true)
        ) {
            throw new CorruptHistoryException();
        }
        return new \Domain\Finance\ValueObject\SourcePostingTarget(
            ['id' => $row['id'], 'code' => $row['code'], 'title' => $row['title']],
        );
    }

    /** Verifies account credit moved from a paid fee against that fee's protected decision. */
    private function feeCredit(
        DomainEvent $event,
        #[\SensitiveParameter] AccountSource $source,
        array $definition,
    ): \Domain\Finance\ValueObject\SourcePostingTarget {
        $credit = new \Domain\ServiceFee\ValueObject\FeeCredit($source->facts);
        $f = $credit->facts;
        $decision = $this->evidence->recordedEvent(new EntityId($f['event_id']));
        $posting = $this->evidence->recordedEvent(new EntityId((string) $event->eventId()));
        [$before, $after, $payload] = $this->feeDecision($decision);
        $d = $payload['details'];
        $p = $event->payload();
        if (
            $payload['action'] !== 'credit' || (string) $decision->event->aggregateId() !== $f['fee_id']
            || $payload['operation_id'] !== $f['operation_id'] || $p['operation_id'] !== $f['operation_id']
            || $d['payment_id'] !== $f['payment_id'] || $d['account_id'] !== $f['account_id']
            || $d['account_id'] !== (string) $event->aggregateId() || $d['minor'] !== $f['minor']
            || $p['type'] !== 'payment' || $p['minor'] !== $d['minor'] || $p['currency'] !== $d['currency']
            || $d['currency'] !== $f['currency'] || $definition['currency'] !== $d['currency']
            || $decision->context->describe() !== $posting->context->describe()
        ) {
            throw new CorruptHistoryException();
        }
        [$counterpart, $offsets] = \Domain\ServiceFee\ValueObject\FeeAccounting::credit($before, $after, $payload);
        if ($counterpart['id'] === $definition['receivable']['id']) {
            throw new CorruptHistoryException();
        }
        return new \Domain\Finance\ValueObject\SourcePostingTarget($counterpart, $offsets);
    }

    /**
     * Verifies the reversal of a fee credit against the fee correction that names it, and returns the paired
     * offsets between unearned fees and recognized income as the fee stands after that correction.
     *
     * @param array{type:string,minor:int,counterpart_id:string} $original
     * @return list<LedgerLine>
     */
    private function feeCreditReversal(DomainEvent $event, array $definition, array $original): array
    {
        $decision = $this->evidence->recordedEvent(new EntityId($event->metadata()['service_fee_correction']));
        $posting = $this->evidence->recordedEvent(new EntityId((string) $event->eventId()));
        [$before, $after, $payload] = $this->feeDecision($decision);
        $d = $payload['details'];
        if (
            $payload['action'] !== 'void_credit' || $d['credit_id'] !== $event->payload()['operation_id']
            || $d['account_id'] !== (string) $event->aggregateId() || $d['minor'] !== $original['minor']
            || $original['type'] !== 'payment' || $d['currency'] !== $definition['currency']
            || $decision->context->describe() !== $posting->context->describe()
            || $original['counterpart_id'] === $definition['receivable']['id']
        ) {
            throw new CorruptHistoryException();
        }
        try {
            return \Domain\ServiceFee\ValueObject\FeeAccounting::creditReversal(
                $before,
                $after,
                $payload,
                $original['counterpart_id'],
            );
        } catch (\DomainException) {
            throw new CorruptHistoryException();
        }
    }

    /** @return array{array<string, mixed>, array<string, mixed>, array<string, mixed>} */
    private function feeDecision(StoredEvent $source): array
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
                    return [$before, $after, $stored->event->payload()];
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
