<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Communications\Service\MessageCipher;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Registration\Waitlist\SectionWaitlist;
use Domain\Registration\Waitlist\WaitlistId;
use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Infrastructure\Persistence\Waitlist\SqlWaitlistRepository;

final readonly class SqlWaitlistRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;
    private SqlWaitlistRepository $views;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private RegistrationRepository $registration,
        private MessageCipher $cipher,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
        $this->views = new SqlWaitlistRepository($sql, $cipher);
    }

    public function run(EntityId $section, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($section, $apply, $window, $budget): string {
            if ($apply) {
                $this->registration->lockSection($section);
            }
            $identity = $this->evidence->row('sis_sections', $section->value) ?? throw new CorruptHistoryException();
            $key = ['section_id' => $section->value];
            $before = $this->inventory($section, $budget);
            $stream = new StreamReference(new WaitlistId($section->value), 'section_waitlist');
            if ($this->history->latest($stream) === null) {
                return $before === [null, []] ? 'not_tracked' : 'not_verified';
            }

            $anchor = $this->evidence->anchor($stream);
            $root = SectionWaitlist::root($stream->aggregateId);
            $receipts = [];
            $cursor = null;
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException('The waitlist history changed.');
                }
                foreach ($page->events as $stored) {
                    $root->accept($stored);
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
            if ($root->playhead() !== (int) $anchor['version']) {
                throw new CorruptHistoryException();
            }
            $receiptStamp = $this->evidence->verifyReceipts($receipts, $budget);
            $wanted = $root->entries();
            if (array_diff_key($before[1], $wanted) !== []) {
                throw new CorruptHistoryException();
            }
            $stateMatches = $this->stateMatches($section, $root);
            $entryChanges = [];
            foreach ($wanted as $id => $entry) {
                $budget->checkTime();
                unset($entry['changed_at']);
                $expected = $key + $entry;
                $old = $this->evidence->row('sis_waitlist_entries', $id);
                if (
                    $old !== ($before[1][$id] ?? null) || ($old !== null && (
                        $old['student_id'] !== $entry['student_id'] || $old['person_id'] !== $entry['person_id'] ||
                        (string) $old['position'] !== (string) $entry['position']
                    ))
                ) {
                    throw new CorruptHistoryException();
                }
                if ($old === null || !$this->entryMatches(new EntityId($id), $expected)) {
                    $entryChanges[$id] = $expected;
                }
            }
            $changed = !$stateMatches || $entryChanges !== [];
            if ($this->inventory($section, $budget) !== $before || $this->evidence->anchor($stream) !== $anchor) {
                throw new ConcurrentModificationException('The waitlist recovery source changed.');
            }
            if ($apply && $changed) {
                if (!$stateMatches) {
                    $values = ['version' => $root->playhead(), 'encrypted_state' => $this->seal($root->projection())]
                        + $root->schedule();
                    if ($before[0] === null) {
                        $this->sql->insert('sis_waitlist_state', $key + $values);
                    } elseif ($this->sql->update('sis_waitlist_state', $values, $key) !== 1) {
                        throw new ConcurrentModificationException('The waitlist state changed.');
                    }
                }
                foreach ($entryChanges as $id => $expected) {
                    $budget->checkTime();
                    $choice = $expected['student_credit_choice'] ?? null;
                    unset($expected['student_credit_choice']);
                    $expected['encrypted_credit_choice'] = $choice === null ? null : $this->seal($choice);
                    if (!isset($before[1][$id])) {
                        $this->sql->insert('sis_waitlist_entries', $expected);
                    } elseif ($this->sql->update('sis_waitlist_entries', $expected, ['id' => $id] + $key) !== 1) {
                        throw new ConcurrentModificationException('A waitlist entry changed.');
                    }
                }
            }
            $final = $this->inventory($section, $budget);
            if ($apply && $changed) {
                if (!$this->stateMatches($section, $root) || count($final[1]) !== count($wanted)) {
                    throw new ConcurrentModificationException('The waitlist state changed.');
                }
                foreach ($wanted as $id => $entry) {
                    $budget->checkTime();
                    unset($entry['changed_at']);
                    if (!$this->entryMatches(new EntityId($id), $key + $entry)) {
                        throw new ConcurrentModificationException('A waitlist entry changed.');
                    }
                }
            } elseif ($final !== $before) {
                throw new ConcurrentModificationException('The waitlist views changed.');
            }
            if (
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $receiptStamp ||
                $this->evidence->row('sis_sections', $section->value) !== $identity ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException('The waitlist recovery boundary changed.');
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function inventory(EntityId $section, HistoryReadBudget $budget): array
    {
        $q = $this->sql->quote(...);
        $states = $this->sql->rows('sis_waitlist_state', ['section_id' => $section->value], 2);
        if (count($states) > 1) {
            throw new CorruptHistoryException();
        }
        $cursor = null;
        $entries = [];
        do {
            $budget->checkTime();
            $page = $this->sql->fetch('SELECT * FROM ' . $q('sis_waitlist_entries') . ' WHERE '
                . $q('section_id') . ' = ?' . ($cursor === null ? '' : ' AND ' . $q('id') . ' > ?')
                . ' ORDER BY ' . $q('id'), $cursor === null ? [$section->value] : [$section->value, $cursor], 100);
            foreach ($page as $row) {
                $cursor = $row['id'];
                if (
                    count($entries) >= SectionWaitlist::MAX_EVENTS ||
                    strlen($row['encrypted_credit_choice'] ?? '') > 4096
                ) {
                    throw new HistoryReadLimitException();
                }
                $entries[$cursor] = $row;
            }
        } while (count($page) === 100);
        return [$states[0] ?? null, $entries];
    }

    private function stateMatches(EntityId $section, SectionWaitlist $root): bool
    {
        try {
            $state = $this->views->observe($section);
            if ($state === null || $state['version'] !== $root->playhead()) {
                return false;
            }
            return WaitlistPolicy::hash($state['projection']) === WaitlistPolicy::hash($root->projection());
        } catch (CorruptHistoryException | \TypeError) {
            return false;
        }
    }

    private function entryMatches(EntityId $entry, array $expected): bool
    {
        try {
            $current = $this->views->entry($entry);
            return $current !== null && WaitlistPolicy::hash($current) === WaitlistPolicy::hash($expected);
        } catch (CorruptHistoryException) {
            return false;
        }
    }

    private function seal(array $value): string
    {
        return $this->cipher->seal(json_encode($value, JSON_THROW_ON_ERROR));
    }
}
