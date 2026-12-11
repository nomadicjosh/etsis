<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use DateTimeImmutable;
use Defuse\Crypto\Exception\WrongKeyOrModifiedCiphertextException;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Enum\HiatusCode;
use Domain\Student\HiatusCase;
use Domain\Student\Repository\HiatusRepository;
use Domain\Student\Service\HiatusLedger;
use Domain\Student\StudentHiatus;
use Domain\Student\ValueObject\HiatusCaseId;
use Infrastructure\Persistence\SqlRecords;
use JsonException;

final readonly class SqlHiatusRecovery
{
    private const string CASES = 'sis_student_hiatuses';
    private const string ACTIONS = 'sis_student_hiatus_actions';
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private HiatusRepository $cases,
        private HiatusLedger $ledger,
        private MessageCipher $cipher,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $id, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($id, $apply, $window, $budget): string {
            $stream = new StreamReference(new HiatusCaseId($id->value), 'hiatus_case');
            $before = $this->evidence->row(self::CASES, $id->value);
            if ($this->history->latest($stream) === null && ($before['history_position'] ?? null) === null) {
                return $before === null ? 'not_found' : 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            $root = HiatusCase::root($stream->aggregateId);
            $receipts = [];
            $events = [];
            $cursor = null;
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException();
                }
                foreach ($page->events as $stored) {
                    $root->acceptHistorical($stored->event);
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                    $payload = $stored->event->payload();
                    if ($payload['action'] !== 'observed') {
                        $operation = $payload['operation_id'];
                        if (isset($events[$operation]) || $stored->operation?->value !== $operation) {
                            throw new CorruptHistoryException();
                        }
                        $events[$operation] = $stored;
                    }
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);

            $current = $root->current() ?? throw new CorruptHistoryException();
            $facts = $current['facts'];
            $student = new EntityId($facts['student_id']);
            if (
                $root->playhead() !== (int) $anchor['version'] ||
                ($before !== null && $before['student_id'] !== $student->value)
            ) {
                throw new CorruptHistoryException();
            }
            if ($apply) {
                $this->cases->lockStudent($student);
                if ($before !== null) {
                    $this->cases->lock($id);
                }
            }
            $owner = $this->evidence->row('sis_students', $student->value) ?? throw new CorruptHistoryException();
            $expected = array_replace($facts, [
                'voided' => (int) $facts['voided'], 'history_position' => $root->playhead(),
            ]);
            $case = new StudentHiatus(
                $id,
                $student,
                HiatusCode::from($facts['code']),
                new DateRange(
                    new DateTimeImmutable($facts['starts_on']),
                    $facts['ends_on'] === null ? null : new DateTimeImmutable($facts['ends_on']),
                ),
                $facts['voided'],
                $facts['version'],
            );
            $this->assertNoOverlap($case);
            $actions = $this->actions($id);
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $this->assertReturnAndLegacy($actions, $events, $root->observed(), $current['return_operation_id']);
            $repair = [];
            foreach ($events as $operation => $stored) {
                $budget->checkTime();
                $row = $actions[$operation] ?? null;
                if (
                    $row === null && $this->sql->fetch(
                        'SELECT id FROM sis_student_hiatus_actions WHERE id = ?',
                        [$operation],
                        1,
                    ) !== []
                ) {
                    throw new CorruptHistoryException();
                }
                if (!$this->matchesAction($stored, $row)) {
                    $repair[$operation] = $stored;
                }
            }
            $headerChanged = !$this->matchesHeader($before, $expected);
            $changed = $headerChanged || $repair !== [];
            if (
                $this->evidence->row(self::CASES, $id->value) !== $before ||
                $this->actions($id) !== $actions
            ) {
                throw new ConcurrentModificationException();
            }
            if ($apply && $changed) {
                if ($headerChanged) {
                    $this->write(self::CASES, $expected, $before);
                }
                foreach ($repair as $operation => $stored) {
                    $budget->checkTime();
                    $payload = $stored->event->payload();
                    $row = [
                        'id' => $operation, 'hiatus_id' => $id->value, 'actor_id' => $stored->context->actor?->value,
                        'action' => $payload['action'], 'created_at' => $payload['confirmed_at'],
                        'encrypted_content' => $this->cipher->seal(json_encode(
                            HiatusLedger::evidencePayload($stored),
                            JSON_THROW_ON_ERROR,
                        )),
                    ];
                    $this->ledger->verifyEvidence($stored, $row);
                    $this->write(self::ACTIONS, $row, $actions[$operation] ?? null);
                    $actions[$operation] = $this->evidence->row(self::ACTIONS, $operation)
                        ?? throw new ConcurrentModificationException();
                    $this->ledger->verifyEvidence($stored, $actions[$operation]);
                }
                ksort($actions);
            }
            $after = $this->evidence->row(self::CASES, $id->value);
            if (
                ($apply ? !$this->matchesHeader($after, $expected) : $after !== $before) ||
                $this->actions($id) !== $actions ||
                $this->evidence->row('sis_students', $student->value) !== $owner ||
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $this->assertNoOverlap($case);
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function assertNoOverlap(StudentHiatus $case): void
    {
        if (!$case->voided && $this->cases->overlaps($case)) {
            throw new CorruptHistoryException();
        }
    }

    private function actions(EntityId $id): array
    {
        // Bound the ciphertext before materializing it. These character lengths also cover ASCII safe hex.
        $length = in_array($this->sql->driver(), ['sqlsrv', 'dblib'], true)
        ? 'DATALENGTH(encrypted_content)' : 'LENGTH(encrypted_content)';
        $size = $this->sql->fetch(
            'SELECT COUNT(*) AS row_count, SUM(' . $length . ') AS total_size'
            . ' FROM sis_student_hiatus_actions WHERE hiatus_id = ?',
            [$id->value],
        )[0];
        if ((int) $size['row_count'] > 1000 || (int) $size['total_size'] > 8_388_608) {
            throw new HistoryReadLimitException();
        }
        $rows = $this->sql->rows(self::ACTIONS, ['hiatus_id' => $id->value], 1000);
        if (count($rows) !== (int) $size['row_count']) {
            throw new HistoryReadLimitException();
        }
        $indexed = array_column($rows, null, 'id');
        ksort($indexed);
        return $indexed;
    }

    private function assertReturnAndLegacy(array $actions, array $events, bool $observed, ?string $returned): void
    {
        foreach ($actions as $operation => $row) {
            if (
                !isset($events[$operation]) &&
                (!$observed || ($row['action'] === 'returned' && $operation !== $returned))
            ) {
                throw new CorruptHistoryException();
            }
        }
        if (
            $returned !== null && !isset($events[$returned]) &&
            ($actions[$returned]['action'] ?? null) !== 'returned'
        ) {
            throw new CorruptHistoryException();
        }
    }

    private function matchesAction(StoredEvent $stored, ?array $row): bool
    {
        if ($row === null || !is_string($row['encrypted_content'])) {
            return false;
        }
        try {
            $this->ledger->verifyEvidence($stored, $row);
            return true;
        } catch (CorruptHistoryException | WrongKeyOrModifiedCiphertextException | JsonException) {
            return false;
        }
    }

    private function matchesHeader(?array $actual, array $expected): bool
    {
        if ($actual === null || $actual['history_position'] === null) {
            return false;
        }
        foreach (['voided', 'version', 'history_position'] as $field) {
            $actual[$field] = (int) $actual[$field];
        }
        return HiatusLedger::same($actual, $expected);
    }

    private function write(string $table, array $row, ?array $before): void
    {
        if ($before === null) {
            $this->sql->insert($table, $row);
        } elseif ($this->sql->update($table, $row, ['id' => $before['id']]) !== 1) {
            throw new ConcurrentModificationException();
        }
    }
}
