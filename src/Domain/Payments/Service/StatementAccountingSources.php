<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

use Domain\Finance\Event\JournalWasPosted;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Payments\ValueObject\SettlementSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Internal source verifier; caller authorizes and holds the finance lock for acceptance. */
final readonly class StatementAccountingSources
{
    public function __construct(private SettlementLedger $ledger, private HistoricalEventStore $history)
    {
    }

    public static function match(SettlementLedger $ledger, array $row, array $payout, bool $bank = false): array
    {
        if (
            !$bank &&
            ($row["converted"] ||
                !in_array(
                    $row["type"],
                    ["charge", "stripe_fee", "stripe_fx_fee", "tax_fee"],
                    true,
                ))
        ) {
            return ["state" => "unsupported", "id" => null];
        }
        $id = SettlementSchema::id(
            array_replace($payout, [
                "transaction_id" => $row["transaction_id"],
            ]),
        );
        $record = $ledger->load($id);
        if ($record === null) {
            return ["state" => "unmatched", "id" => null];
        }
        if ($record["definition"]["action"] !== "reconcile") {
            return ["state" => "offset", "id" => $id->value];
        }
        if (isset($record['definition']['existing_journal'])) {
            try {
                $ledger->links()->verify($record['definition'], current: true);
                if (!$ledger->links()->complete($record['definition'])) {
                    return ['state' => 'different', 'id' => $id->value];
                }
            } catch (\InvalidArgumentException | \Domain\Shared\Exception\ConcurrentModificationException) {
                return ['state' => 'different', 'id' => $id->value];
            }
        }
        $s = $record["definition"]["source"];
        $same =
        $s["merchant"] === $payout["merchant"] &&
        $s["live"] === $payout["live"] &&
        $s["provider"] === "stripe";
        if ($bank) {
            $same =
            $same &&
            $s["kind"] === "payout" &&
            $s["payout_id"] === $payout["payout_id"] &&
            $s["payout_minor"] === $payout["amount_minor"] &&
            $s["currency"] === $payout["currency"];
        } else {
            foreach (
                [
                    "source_id",
                    "transaction_id",
                    "currency",
                    "gross_minor",
                    "fee_minor",
                    "net_minor",
                    "created_on",
                    "available_on",
                ] as $key
            ) {
                $same = $same && $s[$key] === $row[$key];
            }
            $same =
            $same &&
            $s["kind"] ===
            ($row["type"] === "charge"
            ? "payment_fee"
            : "provider_fee");
        }
        return ["state" => $same ? "matched" : "different", "id" => $id->value];
    }

    public static function budget(): HistoryReadBudget
    {
        return new HistoryReadBudget(
            maximumPages: 1000,
            maximumEvents: 10000,
            maximumBytes: 8388608,
            maximumMilliseconds: 3000
        );
    }

    public function capture(
        #[\SensitiveParameter] array $row,
        #[\SensitiveParameter] array $payout,
        bool $bank,
        HistoryReadBudget $budget,
    ): array {
        $budget->checkTime();
        $match = self::match($this->ledger, $row, $payout, $bank);
        if ($match['state'] !== 'matched') {
            throw new \InvalidArgumentException(trans(
                'Resolve every statement entry and the bank payout before certifying ' .
                'accounting.'
            ));
        }
        $id = new EntityId($match['id']);
        $r = $this->ledger->load($id, $budget) ?? throw new CorruptHistoryException();
        $past = $this->ledger->history($id, $budget);
        $last = $past[count($past) - 1];
        if (count($past) !== $r['version'] || $last['event_id'] !== $r['event_id']) {
            throw new CorruptHistoryException();
        }
        $d = $r['definition'];
        $journalEvent = null;
        $allocation = null;
        if (isset($d['existing_journal'])) {
            $j = $this->ledger->links()->verify($d, $budget, true);
            $summary = $this->ledger->links()->summary(new EntityId($d['journal_id']), $budget);
            if (!$summary['complete']) {
                throw new \InvalidArgumentException(trans(
                    'Finish allocating the whole manual journal before certification.',
                ));
            }
            if (isset($d['existing_journal']['allocation'])) {
                $allocation = ['version' => $summary['version'], 'hash' => LedgerSchema::hash($summary)];
            }
            $journalEvent = $j['event_id'];
        } elseif ($d['journal_id'] !== null) {
            $page = $budget->page($this->history, new StreamReference(new JournalId($d['journal_id']), 'journal'));
            $stored = $page->events[0] ?? null;
            if (
                $page->throughVersion !== 1 || count($page->events) !== 1 || $page->nextCursor !== null ||
                !($stored?->event instanceof JournalWasPosted)
            ) {
                throw new \InvalidArgumentException(trans(
                    'A required statement journal is missing or reversed. Review its accounting ' .
                    'first.'
                ));
            }
            $p = $stored->event->payload();
            $actual = $p['lines'];
            $expected = array_map(static fn($line): array => ['account_id' => $line->accountId->value,
                'minor' => $line->amount->minor], SettlementSchema::lines($d));
            $sort = static fn(array $a, array $b): int => strcmp($a['account_id'], $b['account_id']);
            usort($actual, $sort);
            usort($expected, $sort);
            $source = $stored->event->metadata()['ledger_accounting']['source'] ?? null;
            if (
                $p['currency'] !== $d['source']['currency'] || $p['posted_on'] !== $d['posted_on'] ||
                LedgerSchema::hash($actual) !== LedgerSchema::hash($expected) ||
                LedgerSchema::hash($source) !== LedgerSchema::hash(['kind' => 'processor_settlement',
                    'settlement_id' => $r['id'], 'event_id' => $r['event_id']])
            ) {
                throw new CorruptHistoryException();
            }
            $journalEvent = (string) $stored->event->eventId();
        }
        return ['id' => $r['id'], 'version' => $r['version'], 'event_id' => $r['event_id'],
            'definition_hash' => LedgerSchema::hash($d), 'journal_event_id' => $journalEvent,
            'asset_id' => $d['asset']['id'], ...($allocation === null ? [] : ['allocation_state' => $allocation])];
    }

    public function current(#[\SensitiveParameter] array $d, HistoryReadBudget $budget): bool
    {
        try {
            $s = $d['snapshot'];
            if ($s === null) {
                return false;
            }
            $bank = $this->capture(['transaction_id' => $d['payout']['transaction_id']], $d['payout'], true, $budget);
            if (LedgerSchema::hash($bank) !== LedgerSchema::hash($s['bank'])) {
                return false;
            }
            foreach ($s['rows'] as $entry) {
                if (
                    LedgerSchema::hash($this->capture($entry['row'], $d['payout'], false, $budget)) !==
                    LedgerSchema::hash($entry['settlement'])
                ) {
                    return false;
                }
            }
            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }
}
