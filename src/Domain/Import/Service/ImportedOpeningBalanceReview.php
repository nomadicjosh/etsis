<?php

declare(strict_types=1);

namespace Domain\Import\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\BalanceForward;
use Domain\Finance\ValueObject\Money;
use Domain\Import\Event\ImportedOpeningBalanceWasRejected;
use Domain\Import\Event\ImportedOpeningBalanceWasVerified;
use Domain\Import\ImportedOpeningBalanceRecord;
use Domain\Import\Repository\OpeningBalanceImportRepository;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/**
 * Staff review of imported opening balances. Verifying posts each balance once to the student's account for its term
 * as a balance brought forward, attributed to the reviewer with the reason, the source and the import job; a zero
 * balance is verified as a fact with nothing posted. Rejecting keeps the row, marked rejected. Unverified rows are on
 * no account, statement, hold, payment plan, report or 1098-T.
 */
final readonly class ImportedOpeningBalanceReview
{
    public const int PAGE = 25;
    /** Bulk verification covers at most this many students per action. */
    public const int BULK = 100;
    /** One student's unverified rows reviewed and verified together. */
    public const int STUDENT_ROWS = 50;

    public function __construct(
        private OpeningBalanceImportRepository $imports,
        private ImportedOpeningBalanceLedger $ledger,
        private AccountRepository $accounts,
        private LedgerControl $control,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    public function forAccess(StudentAccess $access): self
    {
        return new self(
            $this->imports,
            $this->ledger,
            $this->accounts,
            $this->control,
            $access,
            $this->transactions,
            $this->audit,
            $this->clock,
        );
    }

    /** @return array<string,mixed> */
    public function page(
        string $state = 'unverified',
        ?EntityId $job = null,
        ?EntityId $student = null,
        ?EntityId $after = null,
    ): array {
        $actor = $this->reader();
        if (!in_array($state, ['unverified', 'verified', 'rejected'], true)) {
            throw new InvalidArgumentException(trans('Choose unverified, verified or rejected records.'));
        }
        $rows = $this->imports->page($state, $job, $student, $after, self::PAGE + 1);
        $this->audit->record($actor, 'opening_balance_import.review_opened', $student ?? $job ?? $actor);
        $this->reader($actor);
        $items = array_map(self::describe(...), array_slice($rows, 0, self::PAGE));
        return [
            'state' => $state,
            'job_id' => $job?->value,
            'student_id' => $student?->value,
            'items' => $items,
            'next_after' => count($rows) > self::PAGE ? $items[self::PAGE - 1]['id'] : null,
            'job_students' => $job === null ? null
                : count($this->imports->unverifiedStudentsInJob($job, self::BULK + 1)),
            'can_verify' => $this->can('sis:finance:post'),
        ];
    }

    /**
     * One student's unverified imported balances, with the student's current account balances.
     * @return array<string,mixed>
     */
    public function student(EntityId $student, ?EntityId $job = null): array
    {
        $actor = $this->reader();
        $rows = $this->imports->unverifiedForStudent($student, $job, self::STUDENT_ROWS + 1);
        if (count($rows) > self::STUDENT_ROWS) {
            throw new InvalidArgumentException(trans(
                'This student has more than 50 unverified opening balances. Verify them by import job.',
            ));
        }
        $pending = [];
        foreach ($rows as $row) {
            $pending[$row['currency']] = ($pending[$row['currency']] ?? 0) + (int) $row['amount_minor'];
        }
        $balances = array_map(static fn(array $b): array => ['account_id' => $b['account_id'],
            'term_code' => $b['term_code'], 'currency' => $b['currency'],
            'balance_minor' => (int) ($b['balance_minor'] ?? 0)], $this->imports->balances($student));
        $this->audit->record($actor, 'opening_balance_import.student_reviewed', $student);
        $this->reader($actor);
        return [
            'student_id' => $student->value,
            'job_id' => $job?->value,
            'items' => array_map(self::describe(...), $rows),
            'pending' => $pending,
            'balances' => $balances,
            'can_verify' => $this->can('sis:finance:post'),
        ];
    }

    /**
     * Verifies every unverified imported balance of one student (optionally of one job). The reviewer states how
     * many rows they reviewed; a different count means the rows changed and nothing is verified.
     * @return array{verified:int}
     */
    public function verifyStudent(
        EntityId $student,
        ?EntityId $job,
        int $expected,
        #[\SensitiveParameter] string $reason,
    ): array {
        $reason = $this->reason($reason);
        $actor = $this->decider();
        return $this->transactions->run(function () use ($student, $job, $expected, $reason, $actor): array {
            $this->imports->lockStudent($student);
            $rows = $this->imports->unverifiedForStudent($student, $job, self::STUDENT_ROWS + 1);
            if (count($rows) !== $expected || $expected < 1 || $expected > self::STUDENT_ROWS) {
                throw new ConcurrentModificationException(trans(
                    'The unverified balances for this student changed. Review them again.',
                ));
            }
            foreach ($rows as $row) {
                $this->verifyOne(new EntityId($row['id']), (int) $row['version'], $reason, $actor);
            }
            $this->audit->record($actor, 'opening_balance_import.student_verified', $student);
            $this->decider($actor);
            return ['verified' => count($rows)];
        });
    }

    /**
     * Verifies the unverified balances of up to 100 students of one import job. The reviewer states how many
     * students they reviewed; a different count means the job changed and nothing is verified.
     * @return array{students:int,verified:int,remaining:int}
     */
    public function verifyJob(EntityId $job, int $expected, #[\SensitiveParameter] string $reason): array
    {
        $reason = $this->reason($reason);
        $actor = $this->decider();
        if ($expected < 1 || $expected > self::BULK) {
            throw new InvalidArgumentException(trans('Verify between one and 100 students at a time.'));
        }
        return $this->transactions->run(function () use ($job, $expected, $reason, $actor): array {
            $students = $this->imports->unverifiedStudentsInJob($job, self::BULK + 1);
            if (count($students) !== $expected && !(count($students) > self::BULK && $expected === self::BULK)) {
                throw new ConcurrentModificationException(trans(
                    'The students with unverified balances in this import changed. Review the list again.',
                ));
            }
            $verified = 0;
            foreach (array_slice($students, 0, $expected) as $value) {
                $student = new EntityId($value);
                $this->imports->lockStudent($student);
                $rows = $this->imports->unverifiedForStudent($student, $job, self::STUDENT_ROWS + 1);
                if (count($rows) > self::STUDENT_ROWS) {
                    throw new InvalidArgumentException(trans(
                        'A student in this import has more than 50 unverified balances. Verify that student alone.',
                    ));
                }
                foreach ($rows as $row) {
                    $this->verifyOne(new EntityId($row['id']), (int) $row['version'], $reason, $actor);
                    $verified++;
                }
            }
            $this->audit->record($actor, 'opening_balance_import.job_verified', $job);
            $this->decider($actor);
            return ['students' => min($expected, count($students)), 'verified' => $verified,
                'remaining' => count($this->imports->unverifiedStudentsInJob($job, self::BULK + 1))];
        });
    }

    /**
     * Verification while an import is applied: the confirming staff member verifies the rows that passed every
     * check. The caller owns the transaction and has already checked the import authority.
     * @param list<EntityId> $records
     */
    public function verifyWithinImport(array $records, EntityId $actor, #[\SensitiveParameter] string $reason): void
    {
        $this->decider($actor);
        foreach ($records as $id) {
            $row = $this->imports->record($id) ?? throw new ConcurrentModificationException();
            $this->imports->lockStudent(new EntityId($row['student_id']));
            $this->verifyOne($id, (int) $row['version'], $reason, $actor);
        }
    }

    public function reject(EntityId $id, int $version, #[\SensitiveParameter] string $reason): void
    {
        $reason = $this->reason($reason);
        $actor = $this->decider();
        $this->transactions->run(function () use ($id, $version, $reason, $actor): void {
            $record = $this->imports->lock($id)
                ?? throw new RecordNotFoundException(trans('Imported record not found.'));
            if ($record['state'] === 'rejected' && (int) $record['version'] === $version + 1) {
                if ($record['decided_by'] !== $actor->value) {
                    throw new ConcurrentModificationException(
                        trans('Another reviewer decided this record. Reload it.'),
                    );
                }
                return;
            }
            $this->fresh($record, $version);
            $root = $this->ledger->load($id);
            if ($root->playhead() !== $version || $root->state() !== 'unverified') {
                throw new ConcurrentModificationException(trans('The imported record changed. Review it again.'));
            }
            $operation = DerivedIdentity::from($id, 'reject.' . $version);
            $this->ledger->append($root, ImportedOpeningBalanceWasRejected::class, [
                'decision_id' => $operation->value,
                'previous_decision_id' => $root->decision(),
            ], $operation, $actor, $reason);
            $now = $this->clock->now()->getTimestamp();
            $this->imports->update($id, $version, ['state' => 'rejected', 'version' => $version + 1,
                'decided_by' => $actor->value, 'decided_at' => $now, 'updated_at' => $now]);
            $this->audit->record($actor, 'opening_balance_import.record_rejected', $id);
            $this->decider($actor);
        });
    }

    private function verifyOne(EntityId $id, int $version, #[\SensitiveParameter] string $reason, EntityId $actor): void
    {
        $record = $this->imports->lock($id) ?? throw new RecordNotFoundException(trans('Imported record not found.'));
        $this->fresh($record, $version);
        $root = $this->ledger->load($id);
        $facts = self::facts($record);
        if ($root->playhead() !== $version || $root->state() !== 'unverified' || $root->currentFacts() !== $facts) {
            throw new ConcurrentModificationException(trans('The imported record changed. Review it again.'));
        }
        $student = new EntityId($facts['student_id']);
        $term = new EntityId($facts['term_id']);
        $operation = DerivedIdentity::from($id, 'verify.' . $version);
        $amount = $facts['amount_minor'];
        $account = null;
        $posting = null;
        if ($amount !== 0) {
            $this->assertAccounting($facts);
            $existing = $this->imports->account($student, $term);
            if ($existing !== null && $existing['currency'] !== $facts['currency']) {
                throw new ValidationException([['field' => 'currency', 'message' => trans(
                    'The student\'s account for this term uses another currency. Reject this balance and import ' .
                    'it for another term.',
                )]]);
            }
            $account = $existing['id'] ?? DerivedIdentity::from($operation, 'account')->value;
            $posting = DerivedIdentity::from($operation, 'posting');
        }
        // The decision is recorded first so the posting can name it; both commit together or not at all.
        $decision = $this->ledger->append($root, ImportedOpeningBalanceWasVerified::class, [
            'decision_id' => $operation->value,
            'previous_decision_id' => $root->decision(),
            'account_id' => $account,
            'operation_id' => $posting?->value,
            'facts' => $facts,
        ], $operation, $actor, $reason);
        if ($account !== null && $posting !== null) {
            $accountId = new AccountId($account);
            $studentAccount = $existing === null ? StudentAccount::open($accountId, $student, $term, $facts['currency'])
            : $this->accounts->get($accountId);
            $forward = new BalanceForward([
                'record_id' => $id->value,
                'event_id' => (string) $decision->eventId(),
                'operation_id' => $posting->value,
                'account_id' => $account,
                'minor' => abs($amount),
                'currency' => $facts['currency'],
                'type' => $amount > 0 ? EntryType::Charge->value : EntryType::Payment->value,
                'source' => $record['source'],
                'source_record' => $record['external_id'],
                'as_of' => $facts['as_of'],
                'counterpart_id' => $facts['counterpart_id'],
            ]);
            $studentAccount->post(
                $posting,
                $amount > 0 ? EntryType::Charge : EntryType::Payment,
                new Money(abs($amount), $facts['currency']),
                $actor,
                source: $forward->accountSource(),
            );
            $this->accounts->save($studentAccount, new EventContext(
                $actor,
                $this->clock->now(),
                $posting,
                $operation,
                $reason,
            ));
        }
        $now = $this->clock->now()->getTimestamp();
        $this->imports->update($id, $version, ['state' => 'verified', 'version' => $version + 1,
            'decided_by' => $actor->value, 'decided_at' => $now, 'updated_at' => $now, 'account_id' => $account,
            'operation_id' => $posting?->value]);
        $this->audit->record($actor, 'opening_balance_import.record_verified', $id);
    }

    /** A currency with accounting posts each balance against the opening balance account named at import. */
    private function assertAccounting(array $facts): void
    {
        $book = $this->control->book($facts['currency']);
        if ($book === null) {
            return;
        }
        if (($book['definition']['conversion']['status'] ?? 'active') !== 'active') {
            throw new ValidationException([['field' => 'currency', 'message' => trans(
                'An accounting conversion for this currency is in progress. Verify opening balances after it is ' .
                'complete.',
            )]]);
        }
        if ($facts['counterpart_id'] === null) {
            throw new ValidationException([['field' => 'counterpart', 'message' => trans(
                'This currency now has active accounting. Update the import from the same source with an opening ' .
                'balance account, then verify.',
            )]]);
        }
    }

    /** @param array<string,mixed> $record @return array<string,mixed> */
    public static function facts(array $record): array
    {
        $facts = [];
        foreach (ImportedOpeningBalanceRecord::FACTS as $field) {
            $facts[$field] = $record[$field];
        }
        $facts['amount_minor'] = (int) $facts['amount_minor'];
        $facts['as_of'] = substr((string) $facts['as_of'], 0, 10);
        return $facts;
    }

    private function fresh(array $record, int $version): void
    {
        if ($record['state'] !== 'unverified' || (int) $record['version'] !== $version) {
            throw new ConcurrentModificationException(trans('The imported record changed. Review it again.'));
        }
    }

    /** @return array<string,mixed> */
    private static function describe(array $row): array
    {
        return [
            'id' => $row['id'],
            'job_id' => $row['job_id'],
            'source' => $row['source'],
            'external_id' => $row['external_id'],
            'student_id' => $row['student_id'],
            'given_name' => $row['given_name'],
            'family_name' => $row['family_name'],
            'institutional_id' => $row['institutional_id'],
            'directory_restricted' => (bool) $row['directory_restricted'],
            'term_code' => $row['term_code'],
            'currency' => $row['currency'],
            'amount_minor' => (int) $row['amount_minor'],
            'as_of' => substr((string) $row['as_of'], 0, 10),
            'memo' => $row['memo'],
            'worksheet' => $row['worksheet'],
            'counterpart_code' => $row['counterpart_code'],
            'state' => $row['state'],
            'version' => (int) $row['version'],
            'account_id' => $row['account_id'],
        ];
    }

    private function reason(#[\SensitiveParameter] string $value): string
    {
        $value = trim($value);
        if (
            $value === '' || mb_strlen($value) > 1000 || !mb_check_encoding($value, 'UTF-8') ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1
        ) {
            throw new ValidationException([
                ['field' => 'reason', 'message' => trans('Give a reason of up to 1,000 characters.')],
            ]);
        }
        return $value;
    }

    private function reader(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission('sis:finance:read');
        if (
            $this->access->requirePermission('sis:student:read')->value !== $actor->value ||
            ($expected !== null && $expected->value !== $actor->value)
        ) {
            throw new AccessDeniedException(trans('The reviewer changed.'));
        }
        return $actor;
    }

    private function decider(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission('sis:finance:post');
        $this->reader($actor);
        if ($expected !== null && $expected->value !== $actor->value) {
            throw new AccessDeniedException(trans('The reviewer changed.'));
        }
        return $actor;
    }

    private function can(string $permission): bool
    {
        try {
            $this->access->requirePermission($permission);
            return true;
        } catch (AccessDeniedException) {
            return false;
        }
    }
}
