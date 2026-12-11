<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Codefy\Domain\EventSourcing\EventStream;
use Domain\AcademicRecord\Repository\AcademicCreditRepository;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\AcademicRecord\ValueObject\AcademicCreditId;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\RegistrationPrice;
use Domain\Finance\ValueObject\AccountId;
use Domain\Registration\Repository\EnrollmentHistoryRepository;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Registration\ValueObject\EnrollmentHistoryId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\HistoryVerificationFailedException;
use Domain\Shared\EventSourcing\HistoryVerificationStage;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\SqlStreamPositionBoundary;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlRegistrationRecovery
{
    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private RegistrationRepository $registration,
        private EnrollmentHistoryRepository $enrollments,
        private EnrollmentLedger $enrollmentLedger,
        private AcademicCreditRepository $credits,
        private InstitutionalCreditLedger $creditLedger,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
    }

    public function run(EntityId $enrollment, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($enrollment, $apply, $window, $budget): string {
            $routing = $this->enrollments->mapping($enrollment) ?? throw new CorruptHistoryException();
            $student = new EntityId($routing['student_id']);
            $section = new EntityId($routing['section_id']);
            $term = new EntityId($routing['term_id']);
            if ($apply) {
                $this->registration->lockStudent($student);
                $person = $this->row('sis_students', $student->value)['person_id']
                    ?? throw new CorruptHistoryException();
                $this->registration->lockPerson(new EntityId($person));
                $this->registration->lockSection($section);
            }
            $subjects = $this->sql->rows('sis_academic_credit_streams', ['enrollment_id' => $enrollment->value], 2);
            if (count($subjects) !== 1) {
                throw new CorruptHistoryException();
            }
            $credit = new EntityId($subjects[0]['id']);
            $accountKey = ['student_id' => $student->value, 'term_id' => $term->value];
            $identity = $this->sql->rows('sis_student_accounts', $accountKey, 2);
            if (count($identity) !== 1) {
                throw new CorruptHistoryException();
            }
            $accountId = new AccountId($identity[0]['id']);
            if ($apply) {
                $this->sql->lock('sis_student_accounts', (string) $accountId, 'id');
            }

            $streams = [
                new StreamReference(new EnrollmentHistoryId($enrollment->value), 'enrollment'),
                new StreamReference(new AcademicCreditId($credit->value), 'academic_credit'),
                new StreamReference($accountId, 'student_account'),
            ];
            $anchors = array_map($this->anchor(...), $streams);
            $receipts = [];
            $enrollmentRoot = $this->enrollmentLedger->recoveryFacts(
                $enrollment,
                $budget,
                static function (StoredEvent $event) use (&$receipts, $anchors): void {
                    self::registerReceipt($receipts, $event, $anchors[0]['id']);
                },
            );
            $creditRoot = $this->creditLedger->recoveryFacts(
                $credit,
                $budget,
                observe: static function (StoredEvent $event) use (&$receipts, $anchors): void {
                    self::registerReceipt($receipts, $event, $anchors[1]['id']);
                },
            );
            $facts = $enrollmentRoot->facts() ?? throw new CorruptHistoryException();
            $academic = $creditRoot->credit() ?? throw new CorruptHistoryException();
            $source = $enrollmentRoot->source() ?? throw new CorruptHistoryException();
            $removed = $facts['status'] === 'D';
            if (
                $facts['id'] !== $enrollment->value || $facts['student_id'] !== $student->value ||
                $facts['section_id'] !== $section->value || $facts['term_id'] !== $term->value ||
                $academic['id'] !== $credit->value || $academic['source_id'] !== $enrollment->value ||
                $academic['student_id'] !== $student->value || $academic['term_id'] !== $term->value ||
                $creditRoot->section() !== $section->value || $creditRoot->provenance() !== 'registration' ||
                $creditRoot->registrationCourseId() !== $source['course_id'] ||
                $creditRoot->registrationCourseVersion() !== $source['course_version_id'] ||
                $creditRoot->sectionVersion() !== $enrollmentRoot->sectionVersion() ||
                $removed !== ($academic['status'] === 'D') ||
                $enrollmentRoot->playhead() !== (int) $anchors[0]['version'] ||
                $creditRoot->playhead() !== (int) $anchors[1]['version']
            ) {
                throw new CorruptHistoryException();
            }
            $events = [];
            $cursor = null;
            do {
                $page = $budget->page($this->history, $streams[2], $cursor);
                if ($page->throughVersion !== (int) $anchors[2]['version']) {
                    throw new ConcurrentModificationException('The account source changed.');
                }
                foreach ($page->events as $event) {
                    $events[] = $event->event;
                    self::registerReceipt($receipts, $event, $anchors[2]['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
            $receiptStamp = $this->verifyReceipts($receipts, $budget);
            $account = StudentAccount::reconstituteFromEventStream(new EventStream($accountId, $events));
            if (
                $account->playhead() !== (int) $anchors[2]['version'] ||
                $account->studentId()->value !== $student->value || $account->termId()->value !== $term->value ||
                $account->balance()->currency !== $identity[0]['currency']
            ) {
                throw new CorruptHistoryException();
            }
            if (($facts['basis'] ?? 'standard') !== 'standard') {
                return 'unsupported_scope';
            }
            $charges = $account->courseCharges($enrollment);
            if ($charges === [] && $source['fee_minor'] === 0) {
                return 'unsupported_scope';
            }
            $this->verifyCharges(
                $account,
                $enrollment,
                $charges,
                $source,
                $creditRoot->originalRegisteredCredits()['attempted_milli'] ?? null,
                $removed,
            );

            $posting = new SqlAccountEntryProjection($this->sql);
            $postingBefore = $this->postingInventory((string) $accountId);
            try {
                $posting->verify($account, $events, lockHead: false);
                $postingChanged = false;
            } catch (CorruptHistoryException) {
                $postingChanged = true;
            }
            $postingAfter = $postingChanged ? $posting->snapshot($account, $events) : null;
            $balance = new SqlAccountBalanceProjection($this->sql)->snapshot($account);
            $academicRow = array_diff_key($academic, ['course_version_id' => true]);
            $before = [
                $this->row('sis_enrollments', $enrollment->value),
                $this->row('sis_academic_credits', $credit->value),
                $this->row('sis_account_balances', (string) $accountId),
                $this->row('sis_credit_course_versions', $credit->value),
                $this->row('sis_credit_posting_terms', $credit->value),
            ];
            $next = [
                $removed ? null : $facts + ['basis' => 'standard'],
                $removed ? null : $academicRow + ['basis' => 'standard'],
                $balance,
                $removed || $academic['course_version_id'] === null
                    ? null : ['id' => $credit->value, 'course_version_id' => $academic['course_version_id']],
                $removed || $creditRoot->postingTerm() === null
                    ? null : ['id' => $credit->value] + $creditRoot->postingTerm(),
            ];
            $tables = ['sis_enrollments', 'sis_academic_credits', 'sis_account_balances',
                'sis_credit_course_versions', 'sis_credit_posting_terms'];
            $ids = [$enrollment->value, $credit->value, (string) $accountId, $credit->value, $credit->value];
            $changed = $postingChanged;
            foreach ($tables as $index => $table) {
                $old = $before[$index];
                $wanted = $next[$index];
                if ($old !== null && $wanted === null) {
                    throw new CorruptHistoryException();
                }
                if ($old !== null) {
                    $fence = match ($index) {
                        0 => ['student_id', 'section_id', 'term_id', 'version'],
                        1 => ['student_id', 'source_id', 'term_id', 'credit_type', 'version'],
                        2 => ['position'],
                        default => array_keys($wanted),
                    };
                    foreach ($fence as $field) {
                        if (!array_key_exists($field, $old) || (string) $old[$field] !== (string) $wanted[$field]) {
                            throw new CorruptHistoryException();
                        }
                    }
                }
                if ($this->same($old, $wanted)) {
                    continue;
                }
                $changed = true;
                if ($apply) {
                    if ($this->row($table, $ids[$index]) !== $old) {
                        throw new ConcurrentModificationException('A selected projection changed.');
                    }
                    if ($old === null) {
                        $this->sql->insert($table, $wanted);
                    } elseif ($this->sql->update($table, $wanted, ['id' => $ids[$index]]) !== 1) {
                        throw new ConcurrentModificationException('A selected projection changed.');
                    }
                }
            }
            if ($postingAfter !== null && $apply) {
                $this->replacePostings((string) $accountId, $postingBefore, $postingAfter, $budget);
            }
            if ($apply || !$changed) {
                $this->enrollmentLedger->verifyRecovery($enrollment, $this->registration->section($section), $budget);
                $this->creditLedger->recoveryFacts($credit, $budget, checkCurrent: true);
            }
            foreach ($tables as $index => $table) {
                $expected = $apply ? $next[$index] : $before[$index];
                if (!$this->same($this->row($table, $ids[$index]), $expected)) {
                    throw new ConcurrentModificationException('A selected projection changed.');
                }
            }
            if ($apply || !$postingChanged) {
                $posting->verify($account, $events, lockHead: false);
            } elseif ($this->postingInventory((string) $accountId) !== $postingBefore) {
                throw new ConcurrentModificationException('The posting views changed.');
            }
            if (
                $receiptStamp !== $this->receiptStamp($receipts, $budget) ||
                $anchors !== array_map($this->anchor(...), $streams) ||
                $identity !== $this->sql->rows('sis_student_accounts', $accountKey, 2) ||
                $routing !== $this->enrollments->mapping($enrollment) ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException('The registration recovery boundary changed.');
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function postingInventory(string $account): array
    {
        $head = $this->row('sis_account_entry_heads', $account);
        $q = $this->sql->quote(...);
        $byId = [];
        $cursor = null;
        do {
            $entries = $this->sql->fetch(
                'SELECT * FROM ' . $q('sis_account_entries') . ' WHERE ' . $q('account_id') . ' = ?'
                . ($cursor === null ? '' : ' AND ' . $q('id') . ' > ?') . ' ORDER BY ' . $q('id'),
                $cursor === null ? [$account] : [$account, $cursor],
                100,
            );
            foreach ($entries as $entry) {
                if (count($byId) >= 2000) {
                    throw new HistoryReadLimitException();
                }
                if (isset($byId[$entry['id']]) || $entry['account_id'] !== $account) {
                    throw new CorruptHistoryException();
                }
                $cursor = $entry['id'];
                $byId[$cursor] = $entry;
            }
        } while (count($entries) === 100);
        return ['head' => $head, 'entries' => $byId];
    }

    private function replacePostings(string $account, array $before, array $after, HistoryReadBudget $budget): void
    {
        if ($this->postingInventory($account) !== $before) {
            throw new ConcurrentModificationException('The posting views changed.');
        }
        if ($before['head'] === null) {
            $this->sql->insert('sis_account_entry_heads', $after['head']);
        } elseif (!$this->same($before['head'], $after['head'])) {
            if ($this->sql->update('sis_account_entry_heads', $after['head'], ['id' => $account]) !== 1) {
                throw new ConcurrentModificationException('The posting view head changed.');
            }
        }
        $planned = array_column($after['entries'], null, 'id');
        foreach ($before['entries'] as $id => $old) {
            $budget->checkTime();
            if (isset($planned[$id]) && $this->same($old, $planned[$id])) {
                unset($planned[$id]);
                continue;
            }
            $this->sql->execute('DELETE FROM ' . $this->sql->quote('sis_account_entries') . ' WHERE '
                . $this->sql->quote('account_id') . ' = ? AND ' . $this->sql->quote('id') . ' = ?', [$account, $id]);
        }
        foreach ($planned as $row) {
            $budget->checkTime();
            $this->sql->insert('sis_account_entries', $row);
        }
    }

    /** @param array<string, array{stream: string, count: int}> $receipts */
    private static function registerReceipt(array &$receipts, StoredEvent $event, string $stream): void
    {
        $id = $event->operation?->value ?? throw new CorruptHistoryException();
        $receipts[$id] ??= ['stream' => $stream, 'count' => 0];
        if ($receipts[$id]['stream'] !== $stream) {
            throw new CorruptHistoryException();
        }
        ++$receipts[$id]['count'];
    }

    /** @param array<string, array{stream: string, count: int}> $receipts */
    private function verifyReceipts(array $receipts, HistoryReadBudget $budget): array
    {
        try {
            $stamp = $this->receiptStamp($receipts, $budget);
            foreach ($receipts as $id => $receipt) {
                $budget->checkTime();
                if ($this->history->verifyOperation(new EntityId($id)) !== $receipt['count']) {
                    throw new CorruptHistoryException();
                }
            }
            if ($stamp !== $this->receiptStamp($receipts, $budget)) {
                throw new ConcurrentModificationException('The receipt evidence changed.');
            }
            return $stamp;
        } catch (CorruptHistoryException $failure) {
            throw new HistoryVerificationFailedException(
                kind: $failure->kind,
                stage: HistoryVerificationStage::OperationReceipt,
            );
        }
    }

    /** @param array<string, array{stream: string, count: int}> $receipts */
    private function receiptStamp(array $receipts, HistoryReadBudget $budget): array
    {
        $stamp = [];
        foreach ($receipts as $id => $receipt) {
            $budget->checkTime();
            $row = $this->row('sis_history_operations', $id);
            if (($row['stream_id'] ?? null) !== $receipt['stream']) {
                throw new CorruptHistoryException();
            }
            $stamp[$id] = hash('sha256', $row['sealed_receipt']);
        }
        return $stamp;
    }

    /** @param list<EntityId> $charges */
    private function verifyCharges(
        StudentAccount $account,
        EntityId $enrollment,
        array $charges,
        array $source,
        ?int $registered,
        bool $removed,
    ): void {
        $base = $account->entry($enrollment);
        if (
            ($source['fee_minor'] === 0 && $base !== null) ||
            ($source['fee_minor'] > 0 && ($base === null || ($base['charge_source'] ?? null) !== 'section_fee' ||
                $base['minor'] !== $source['fee_minor'] || $base['currency'] !== $source['currency']))
        ) {
            throw new CorruptHistoryException();
        }
        foreach ($charges as $operation) {
            $charge = $account->entry($operation) ?? throw new CorruptHistoryException();
            if ($charge['type'] !== 'charge' || $charge['reversed'] !== $removed) {
                throw new CorruptHistoryException();
            }
            if ($operation->value === $enrollment->value) {
                continue;
            }
            $price = RegistrationPrice::fromRecorded($charge['registration_price'] ?? []);
            if (
                $price->enrollment->value !== $enrollment->value || $price->creditsMilli !== $registered ||
                !in_array($charge['charge_source'] ?? null, ['credit_tuition', 'credit_fee'], true) ||
                $price->amount->minor !== $charge['minor'] || $price->amount->currency !== $charge['currency']
            ) {
                throw new CorruptHistoryException();
            }
        }
    }

    private function anchor(StreamReference $stream): array
    {
        $rows = $this->sql->rows('sis_history_streams', [
            'stream_type' => $stream->type, 'aggregate_id' => (string) $stream->aggregateId,
        ], 2);
        if (count($rows) !== 1 || $this->history->latest($stream)?->hash !== $rows[0]['head_hash']) {
            throw new CorruptHistoryException();
        }
        SqlStreamPositionBoundary::assertCommitted($this->sql, new EntityId($rows[0]['id']));
        return $rows[0];
    }

    private function row(string $table, string $id): ?array
    {
        $rows = $this->sql->rows($table, ['id' => $id], 2);
        if (count($rows) > 1) {
            throw new CorruptHistoryException();
        }
        return $rows[0] ?? null;
    }

    private function same(?array $actual, ?array $expected): bool
    {
        if ($actual === null || $expected === null) {
            return $actual === $expected;
        }
        foreach ($expected as $key => $value) {
            if (!array_key_exists($key, $actual)) {
                return false;
            }
            if ($value === null ? $actual[$key] !== null : (string) $actual[$key] !== (string) $value) {
                return false;
            }
        }
        return true;
    }
}
