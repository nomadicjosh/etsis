<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Codefy\Domain\EventSourcing\EventStream;
use Domain\Finance\Event\JournalWasPosted;
use Domain\Finance\Event\JournalWasReversed;
use Domain\Finance\Journal;
use Domain\Finance\Repository\GeneralLedgerSource;
use Domain\Finance\ValueObject\JournalId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StreamReference;
use Infrastructure\Persistence\SqlRecords;

use function Codefy\Framework\Helpers\trans;

/** Routing is compared with protected journal facts before any date/currency selection. */
final readonly class SqlGeneralLedgerSource implements GeneralLedgerSource
{
    public function __construct(private SqlRecords $sql, private HistoricalEventStore $history)
    {
    }

    public function capture(): array
    {
        $budget = new HistoryReadBudget(1000, 2000, 8 * 1024 * 1024, 4000);
        $journals = $this->sql->quote('sis_journals');
        $streams = $this->sql->quote('sis_history_streams');
        $events = $this->sql->quote('sis_history_events');
        // Also detect retained journal events whose stream header has disappeared.
        if (
            $this->sql->fetch(
                "SELECT e.id FROM $events e LEFT JOIN $streams s ON s.id = e.stream_id "
                . 'WHERE e.event_type IN (?, ?) AND (s.id IS NULL OR s.stream_type <> ?)',
                [JournalWasPosted::class, JournalWasReversed::class, 'journal'],
                1,
            ) !== []
        ) {
            throw new CorruptHistoryException();
        }
        // Limit the combined inventory, including on drivers whose limiter uses SELECT TOP.
        $discovery = "SELECT id FROM (SELECT id FROM $journals UNION SELECT aggregate_id AS id FROM $streams "
        . 'WHERE stream_type = ?) ledger_roots ORDER BY id';
        $roots = $this->sql->fetch(
            $discovery,
            ['journal'],
            1000,
        );
        if (count($roots) === 1000 && $this->sql->fetchPage($discovery, ['journal'], 1, 1000) !== []) {
            throw new HistoryReadLimitException(trans('This ledger exceeds the interactive report limit.'));
        }
        $result = ['journals' => [], 'accounts' => []];
        $digest = hash_init('sha256');
        $lineCount = 0;
        foreach ($roots as $root) {
            $id = new JournalId($root['id']);
            $header = $this->sql->rows('sis_journals', ['id' => (string) $id], 1)[0] ?? null;
            $page = $budget->page($this->history, new StreamReference($id, 'journal'));
            if (
                $header === null || $page->nextCursor !== null ||
                !in_array($page->throughVersion, [1, 2], true) ||
                count($page->events) !== $page->throughVersion
            ) {
                throw new CorruptHistoryException();
            }
            $domainEvents = [];
            $recordedAt = [];
            foreach ($page->events as $index => $stored) {
                $event = $stored->event;
                if (
                    $event->playhead() !== $index + 1 ||
                    ($index === 0 && !$event instanceof JournalWasPosted) ||
                    ($index === 1 && !$event instanceof JournalWasReversed)
                ) {
                    throw new CorruptHistoryException();
                }
                $domainEvents[] = $event;
                $recordedAt[] = $stored->recordedAt->format('Y-m-d\TH:i:s.uP');
                hash_update($digest, json_encode(
                    [(string) $id, $index + 1, $stored->id->value, $stored->hash, $recordedAt[$index]],
                    JSON_THROW_ON_ERROR,
                ));
            }
            $lineCount += count($domainEvents[0]->payload()['lines']) * $page->throughVersion;
            if ($lineCount > 10000) {
                throw new HistoryReadLimitException(trans('This ledger exceeds the interactive report limit.'));
            }
            $journal = Journal::reconstituteFromEventStream(new EventStream($id, $domainEvents));
            if (
                $header['reference'] !== $journal->reference() || $header['currency'] !== $journal->currency() ||
                $header['posted_on'] !== $journal->postedOn()
            ) {
                throw new CorruptHistoryException();
            }
            foreach ($journal->lines() as $line) {
                $account = $line->accountId->value;
                if (!isset($result['accounts'][$account])) {
                    $row = $this->sql->rows('sis_ledger_accounts', ['id' => $account], 1)[0] ?? null;
                    if ($row === null) {
                        throw new CorruptHistoryException();
                    }
                    $result['accounts'][$account] = array_intersect_key(
                        $row,
                        array_flip(['id', 'code', 'title', 'currency']),
                    );
                }
                if ($result['accounts'][$account]['currency'] !== $journal->currency()) {
                    throw new CorruptHistoryException();
                }
            }
            $result['journals'][] = ['journal' => $journal, 'recorded_at' => $recordedAt];
            $budget->checkTime();
        }
        ksort($result['accounts']);
        hash_update($digest, json_encode($result['accounts'], JSON_THROW_ON_ERROR));
        $budget->checkTime();
        return ['fingerprint' => hash_final($digest)] + $result;
    }
}
