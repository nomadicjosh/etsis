<?php

declare(strict_types=1);

namespace Domain\Advising\Service;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Advising\Repository\AdvisingRetentionRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/**
 * Advising record retention. A student's advising working records (check-in conversations, appointments and the
 * personal notices about them) are kept for the institution's period after the later of the student's last enrollment
 * and the newest of those records. A scheduled scan then lists the student for staff review; nothing is ever deleted
 * automatically. Staff approve deletion or keep the records longer, each after review with a reason. A legal hold
 * pauses deletion. Deletion leaves a disposition record of types, counts and dates, never content. Advisor
 * assignments, registrations and academic records are event-backed history and are never touched here.
 */
final readonly class AdvisingRetention
{
    public const string RETENTION = 'sis:advising:retention';
    public const string LEGAL_HOLD = 'sis:advising:legal-hold';
    public const int DEFAULT_YEARS = 5;
    public const int MIN_YEARS = 1;
    public const int MAX_YEARS = 50;
    public const int MAX_KEEP_YEARS = 10;
    public const int PAGE = 25;
    public const int HOLD_PAGE = 100;
    private const string DASHBOARD = 'admin:dashboard';
    private const string STUDENT_READ = 'sis:student:read';
    private const array ACTIONS = ['dispose', 'keep'];

    public function __construct(
        private AdvisingRetentionRepository $records,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
        private MessageCipher $cipher,
    ) {
    }

    /**
     * Examine a bounded batch of students with advising records, continuing where the last run stopped. Students past
     * retention, not enrolled and not on a legal hold are listed for review; listings that no longer apply are
     * removed. Deletes no advising record and writes no history.
     *
     * @return array{examined:int,queued:int,removed:int,wrapped:bool}
     */
    public function scan(int $limit): array
    {
        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException('Choose a batch size from 1 to 500.');
        }
        $policy = $this->records->policy();
        $students = $this->records->studentsWithRecords($policy['scan_after'], $limit);
        $today = $this->today();
        $queued = 0;
        $removed = 0;
        foreach ($students as $id) {
            $student = new EntityId($id);
            [$q, $r] = $this->transactions->run(fn (): array => $this->list($student, $today, $policy['years']));
            $queued += $q;
            $removed += $r;
        }
        $wrapped = count($students) < $limit;
        $this->records->saveScanCursor($wrapped ? null : end($students));
        return ['examined' => count($students), 'queued' => $queued, 'removed' => $removed, 'wrapped' => $wrapped];
    }

    /**
     * The retention period, one page of students waiting for review and the active legal holds. Records nothing.
     *
     * @return array<string,mixed>
     */
    public function page(?string $cursor = null): array
    {
        [$actor, $decide, $hold] = $this->reader();
        $after = null;
        if ($cursor !== null) {
            if (preg_match('/\A(\d{4}-\d{2}-\d{2})\.([0-9A-HJKMNP-TV-Z]{26})\z/', $cursor, $m) !== 1) {
                throw new ValidationException([['field' => 'after', 'message' => trans('Start the list again.')]]);
            }
            $after = ['eligible_on' => $m[1], 'id' => $m[2]];
        }
        $policy = $this->records->policy();
        $queue = [];
        $next = null;
        if ($decide) {
            $rows = $this->records->pending($after, self::PAGE + 1);
            if (count($rows) > self::PAGE) {
                $rows = array_slice($rows, 0, self::PAGE);
                $last = $rows[self::PAGE - 1];
                $next = $last['eligible_on'] . '.' . $last['id'];
            }
            $queue = $rows;
        }
        $holds = $this->records->activeHolds(self::HOLD_PAGE + 1);
        $more = count($holds) > self::HOLD_PAGE;
        $holds = array_slice($holds, 0, self::HOLD_PAGE);
        $names = $this->records->students(array_values(array_unique([
            ...array_map(static fn (array $row): string => (string) $row['student_id'], $queue),
            ...array_map(static fn (array $row): string => (string) $row['student_id'], $holds),
        ])));
        $result = [
            'policy' => ['years' => $policy['years'], 'version' => $policy['version'],
                'updated_at' => $policy['updated_at'] > 0 ? gmdate('Y-m-d\TH:i:s\Z', $policy['updated_at']) : null],
            'can_decide' => $decide,
            'can_hold' => $hold,
            'queue' => array_map(fn (array $row): array => $this->item($row, $names), $queue),
            'next' => $next,
            'holds' => array_map(fn (array $row): array => $this->holdItem($row, $names), $holds),
            'more_holds' => $more,
            'max_keep_years' => self::MAX_KEEP_YEARS,
            'today' => $this->today(),
            // A fresh reference for placing a legal hold, so a retried request is applied once.
            'new_operation' => EntityId::generate()->value,
        ];
        $this->reader($actor);
        return $result;
    }

    /** Change the retention period. Applies to the next scan and to every later approval. */
    public function savePolicy(int $years, int $version): void
    {
        $actor = $this->decider();
        if ($years < self::MIN_YEARS || $years > self::MAX_YEARS) {
            throw new ValidationException([['field' => 'years', 'message' => trans(
                'Choose a whole number of years from 1 to 50.'
            )]]);
        }
        $this->transactions->run(function () use ($actor, $years, $version): void {
            $current = $this->records->policy(true);
            if (
                $current['version'] !== $version || !$this->records->savePolicy(
                    $years,
                    $version,
                    $actor,
                    $this->clock->now()->getTimestamp(),
                )
            ) {
                throw new ConcurrentModificationException(trans(
                    'The retention period changed since you opened it. Refresh and try again.'
                ));
            }
            $this->audit->record($actor, 'advising.retention_policy_changed', new EntityId(self::policyId()));
            $this->decider($actor);
        });
    }

    /**
     * Check a proposed deletion or keep against the student's records as they are now and issue a short-lived proof.
     * Reviewing changes nothing.
     *
     * @return array<string,mixed>
     */
    public function review(EntityId $queue, int $version, string $action, string $reason, int $years = 0): array
    {
        $actor = $this->decider();
        $action = $this->action($action);
        $reason = $this->reason($reason);
        $years = $this->keepYears($action, $years);
        return $this->transactions->run(function () use ($actor, $queue, $version, $action, $reason, $years): array {
            [$row, $basis] = $this->current($queue, $version, $action, $actor, false);
            $operation = EntityId::generate();
            $token = $this->proof->issue(
                'advising-retention',
                $action,
                $queue,
                $actor,
                $operation,
                $this->revision($version, $years, $reason, $basis),
            );
            $this->audit->record($actor, 'advising.retention_reviewed', new EntityId((string) $row['student_id']));
            $names = $this->records->students([(string) $row['student_id']]);
            $this->decider($actor);
            return [
                'operation_id' => $operation->value,
                'review_token' => $token,
                'action' => $action,
                'keep_years' => $years,
                'item' => $this->item([...$row, ...$this->counts($basis)], $names),
            ];
        });
    }

    /** Apply a reviewed decision once. Retrying the same operation returns the original result. */
    public function confirm(
        EntityId $queue,
        int $version,
        string $action,
        string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        int $years = 0,
    ): void {
        $actor = $this->decider();
        $action = $this->action($action);
        $reason = $this->reason($reason);
        $years = $this->keepYears($action, $years);
        $this->transactions->run(function () use (
            $actor,
            $queue,
            $version,
            $action,
            $reason,
            $operation,
            $token,
            $years,
        ): void {
            $receipt = $this->records->decision($operation);
            if ($receipt !== null) {
                $this->matches($receipt, $actor, $queue, $version, $action, $reason, $years);
                return;
            }
            [$row, $basis] = $this->current($queue, $version, $action, $actor, true);
            $this->proof->validate(
                $token,
                'advising-retention',
                $action,
                $queue,
                $actor,
                $operation,
                $this->revision($version, $years, $reason, $basis),
            );
            $student = new EntityId((string) $row['student_id']);
            $policy = $this->records->policy();
            $now = $this->clock->now()->getTimestamp();
            if ($action === 'dispose') {
                $removed = $this->records->dispose($student);
                if (
                    $removed['checkins'] !== $basis['checkins'] || $removed['appointments'] !== $basis['appointments']
                    || $removed['updates'] !== $basis['updates']
                ) {
                    throw new ConcurrentModificationException($this->changed());
                }
                $changes = ['state' => 'disposed', 'version' => $version + 1, 'keep_until' => null];
            } else {
                $until = new DateTimeImmutable($this->today(), new DateTimeZone('UTC'))
                    ->modify('+' . $years . ' years');
                $changes = ['state' => 'kept', 'version' => $version + 1, 'keep_until' => $until->format('Y-m-d')];
            }
            if (!$this->records->updateQueued($queue, $version, $changes)) {
                throw new ConcurrentModificationException($this->changed());
            }
            $this->records->recordDecision([
                'id' => $operation->value,
                'queue_id' => $queue->value,
                'student_id' => $student->value,
                'action' => $action,
                'actor_id' => $actor->value,
                'queue_version' => $version,
                'decided_at' => $now,
                'checkins' => $basis['checkins'],
                'appointments' => $basis['appointments'],
                'updates' => $basis['updates'],
                'earliest_on' => (string) ($basis['earliest_on'] ?? $basis['latest_record_on']),
                'latest_record_on' => (string) $basis['latest_record_on'],
                'last_enrolled_on' => $basis['last_enrolled_on'],
                'keep_years' => $years,
                'policy_years' => $policy['years'],
                'sealed_reason' => $this->seal('advising.retention.decision', $operation, $reason),
            ]);
            $this->audit->record(
                $actor,
                $action === 'dispose' ? 'advising.records_disposed' : 'advising.records_kept',
                $student,
            );
            $this->decider($actor);
        });
    }

    /**
     * The accepted decision for an operation, read back for the same staff member. Records nothing.
     *
     * @return array<string,mixed>
     */
    public function resolved(
        EntityId $queue,
        int $version,
        string $action,
        string $reason,
        EntityId $operation,
        int $years = 0,
    ): array {
        $actor = $this->decider();
        $action = $this->action($action);
        $years = $this->keepYears($action, $years);
        $receipt = $this->records->decision($operation) ?? throw new RecordNotFoundException();
        $this->matches($receipt, $actor, $queue, $version, $action, $this->reason($reason), $years);
        $this->decider($actor);
        return [
            'operation_id' => $operation->value,
            'queue_id' => $queue->value,
            'action' => (string) $receipt['action'],
            'checkins' => (int) $receipt['checkins'],
            'appointments' => (int) $receipt['appointments'],
            'updates' => (int) $receipt['updates'],
            'keep_years' => (int) $receipt['keep_years'],
            'recorded_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $receipt['decided_at']),
        ];
    }

    /**
     * Place a legal hold on a student's advising records, found by institutional ID. The same operation placed again
     * returns the original hold.
     *
     * @return array<string,mixed>
     */
    public function placeHold(string $institutionalId, string $reason, EntityId $operation): array
    {
        $actor = $this->holder();
        $reason = $this->reason($reason);
        $institutionalId = trim($institutionalId);
        if ($institutionalId === '' || strlen($institutionalId) > 32) {
            throw new ValidationException([['field' => 'institutional_id', 'message' => trans(
                'Enter the student\'s institutional ID.'
            )]]);
        }
        return $this->transactions->run(function () use ($actor, $institutionalId, $reason, $operation): array {
            $id = $this->records->studentByInstitutionalId($institutionalId);
            if ($id === null) {
                throw new ValidationException([['field' => 'institutional_id', 'message' => trans(
                    'No student record has that institutional ID.'
                )]]);
            }
            $student = new EntityId($id);
            $existing = $this->records->hold($operation);
            if ($existing !== null) {
                if (
                    $existing['placed_by'] !== $actor->value || $existing['student_id'] !== $student->value
                    || !hash_equals($this->open('advising.legal_hold.place', $existing, 'sealed_reason'), $reason)
                ) {
                    throw new ConcurrentModificationException(trans(
                        'This reference belongs to a different decision. Refresh and try again.'
                    ));
                }
                return $this->holdResult($existing);
            }
            $this->records->lockStudent($student);
            if ($this->records->activeHold($student) !== null) {
                throw new ValidationException([['field' => 'institutional_id', 'message' => trans(
                    'This student\'s advising records are already on a legal hold.'
                )]]);
            }
            $row = [
                'id' => $operation->value,
                'student_id' => $student->value,
                'state' => 'active',
                'version' => 1,
                'placed_by' => $actor->value,
                'placed_at' => $this->clock->now()->getTimestamp(),
                'sealed_reason' => $this->seal('advising.legal_hold.place', $operation, $reason),
                'released_by' => null,
                'released_at' => null,
                'release_operation' => null,
                'sealed_release' => null,
            ];
            $this->records->placeHold($row);
            // A student on hold leaves the review queue now; the scan lists them again after release.
            $this->records->removePending($student);
            $this->audit->record($actor, 'advising.legal_hold_placed', $student);
            $this->holder($actor);
            return $this->holdResult($row);
        });
    }

    /** Release an active legal hold. The same operation released again returns the original result. */
    public function releaseHold(EntityId $hold, int $version, string $reason, EntityId $operation): array
    {
        $actor = $this->holder();
        $reason = $this->reason($reason);
        return $this->transactions->run(function () use ($actor, $hold, $version, $reason, $operation): array {
            $row = $this->records->hold($hold, true) ?? throw new RecordNotFoundException(trans(
                'This legal hold was not found.'
            ));
            if ($row['state'] === 'released' && $row['release_operation'] === $operation->value) {
                if (
                    $row['released_by'] !== $actor->value
                    || !hash_equals($this->open('advising.legal_hold.release', $row, 'sealed_release'), $reason)
                ) {
                    throw new ConcurrentModificationException(trans(
                        'This reference belongs to a different decision. Refresh and try again.'
                    ));
                }
                return $this->holdResult($row);
            }
            if ($row['state'] !== 'active' || (int) $row['version'] !== $version) {
                throw new ConcurrentModificationException(trans(
                    'This legal hold changed since you opened it. Refresh and try again.'
                ));
            }
            $changes = [
                'released_by' => $actor->value,
                'released_at' => $this->clock->now()->getTimestamp(),
                'release_operation' => $operation->value,
                'sealed_release' => $this->sealFor('advising.legal_hold.release', $hold, $operation, $reason),
            ];
            if (!$this->records->releaseHold($hold, $version, $changes)) {
                throw new ConcurrentModificationException();
            }
            $this->audit->record($actor, 'advising.legal_hold_released', new EntityId((string) $row['student_id']));
            $this->holder($actor);
            return $this->holdResult([...$row, ...$changes, 'state' => 'released', 'version' => $version + 1]);
        });
    }

    /** Whether older advising records of this student were deleted under the retention policy. */
    public function removedFor(EntityId $student): bool
    {
        return $this->records->disposed($student);
    }

    public static function policyId(): string
    {
        return '00000000000000000000000000';
    }

    /**
     * Whether the student's records are past retention now, with what it was measured from.
     *
     * @return array{eligible:bool,why:?string,eligible_on:?string,basis:array<string,mixed>}
     */
    public function evaluate(EntityId $student, string $today, int $years): array
    {
        $basis = $this->records->basis($student, $today);
        $from = max(array_filter([$basis['last_enrolled_on'], $basis['latest_record_on']]) ?: ['']);
        if ($basis['checkins'] + $basis['appointments'] === 0 || $from === '') {
            return ['eligible' => false, 'why' => 'none', 'eligible_on' => null, 'basis' => $basis];
        }
        $eligibleOn = new DateTimeImmutable($from, new DateTimeZone('UTC'))->modify('+' . $years . ' years')
            ->format('Y-m-d');
        $why = match (true) {
            $basis['enrolled_now'] => 'enrolled',
            $eligibleOn > $today => 'retention',
            $this->records->activeHold($student) !== null => 'hold',
            default => null,
        };
        return ['eligible' => $why === null, 'why' => $why, 'eligible_on' => $eligibleOn, 'basis' => $basis];
    }

    /** @return array{0:int,1:int} queued, removed */
    private function list(EntityId $student, string $today, int $years): array
    {
        $result = $this->evaluate($student, $today, $years);
        $row = $this->records->queuedFor($student);
        if (!$result['eligible']) {
            return [0, $row !== null && $row['state'] === 'pending' ? $this->records->removePending($student) : 0];
        }
        if ($row !== null && $row['state'] === 'kept' && (string) $row['keep_until'] > $today) {
            return [0, 0];
        }
        $b = $result['basis'];
        $fields = [
            'state' => 'pending',
            'last_enrolled_on' => $b['last_enrolled_on'],
            'latest_record_on' => (string) $b['latest_record_on'],
            'eligible_on' => (string) $result['eligible_on'],
            'earliest_on' => (string) ($b['earliest_on'] ?? $b['latest_record_on']),
            ...$this->counts($b),
            'keep_until' => null,
        ];
        if ($row === null) {
            $this->records->saveQueued(['id' => EntityId::generate()->value, 'student_id' => $student->value,
                'version' => 1, 'queued_at' => $this->clock->now()->getTimestamp(), ...$fields]);
            return [1, 0];
        }
        $same = array_intersect_key($row, $fields);
        ksort($same);
        $want = array_map(static fn (mixed $v): mixed => is_int($v) ? (string) $v : $v, $fields);
        $have = array_map(static fn (mixed $v): mixed => is_int($v) ? (string) $v : $v, $same);
        ksort($want);
        if ($want == $have) {
            return [0, 0];
        }
        $this->records->updateQueued(new EntityId((string) $row['id']), (int) $row['version'], [
            ...$fields,
            'version' => (int) $row['version'] + 1,
            'queued_at' => $row['state'] === 'pending' ? (int) $row['queued_at'] : $this->clock->now()->getTimestamp(),
        ]);
        return [$row['state'] === 'pending' ? 0 : 1, 0];
    }

    /**
     * The queued row, re-checked against the records as they are now.
     *
     * @return array{0:array<string,mixed>,1:array<string,mixed>}
     */
    private function current(EntityId $queue, int $version, string $action, EntityId $actor, bool $lock): array
    {
        $gone = fn (): RecordNotFoundException => new RecordNotFoundException(trans(
            'This student is no longer waiting for review.'
        ));
        $row = $this->records->queued($queue) ?? throw $gone();
        $student = new EntityId((string) $row['student_id']);
        if ($lock) {
            // The student first, then the queue row: the same order a legal hold takes.
            $this->records->lockStudent($student);
            $row = $this->records->queued($queue, true) ?? throw $gone();
        }
        if ($row['state'] !== 'pending' || (int) $row['version'] !== $version) {
            throw new ConcurrentModificationException($this->changed());
        }
        $result = $this->evaluate($student, $this->today(), $this->records->policy()['years']);
        if ($result['why'] === 'hold') {
            throw new ValidationException([['field' => 'action', 'message' => trans(
                'This student\'s advising records are on a legal hold, so they cannot be deleted or reviewed now.'
            )]]);
        }
        if (!$result['eligible']) {
            // Enrolled again, a newer record, or a longer retention period since the scan listed the student.
            throw new ConcurrentModificationException(trans(
                'These records are no longer past the retention period. Refresh the list.'
            ));
        }
        $basis = $result['basis'];
        if (
            $basis['checkins'] !== (int) $row['checkins'] || $basis['appointments'] !== (int) $row['appointments']
            || $basis['updates'] !== (int) $row['updates']
        ) {
            throw new ConcurrentModificationException($this->changed());
        }
        if ($action === 'dispose') {
            // Separation of duties: whoever released this student's last legal hold cannot also approve deletion.
            $released = $this->records->latestReleasedHold($student);
            if ($released !== null && $released['released_by'] === $actor->value) {
                throw new AccessDeniedException(trans(
                    'You released this student\'s legal hold, so another person must approve deleting the records.'
                ));
            }
        }
        return [$row, $basis];
    }

    /** @param array<string,mixed> $receipt */
    private function matches(
        array $receipt,
        EntityId $actor,
        EntityId $queue,
        int $version,
        string $action,
        string $reason,
        int $years,
    ): void {
        if ($receipt['actor_id'] !== $actor->value) {
            throw new AccessDeniedException();
        }
        if (
            $receipt['queue_id'] !== $queue->value || $receipt['action'] !== $action
            || (int) $receipt['queue_version'] !== $version || (int) $receipt['keep_years'] !== $years
            || !hash_equals($this->open('advising.retention.decision', $receipt, 'sealed_reason'), $reason)
        ) {
            throw new ConcurrentModificationException(trans(
                'This reference belongs to a different decision. Refresh the list and review it again.'
            ));
        }
    }

    /**
     * @param array<string,mixed> $row
     * @param array<string,array{name:string,institutional_id:?string}> $names
     * @return array<string,mixed>
     */
    private function item(array $row, array $names): array
    {
        $student = $names[(string) $row['student_id']] ?? null;
        return [
            'id' => (string) $row['id'],
            'version' => (int) $row['version'],
            'student_id' => (string) $row['student_id'],
            'name' => $student === null || $student['name'] === '' ? null : $student['name'],
            'institutional_id' => $student['institutional_id'] ?? null,
            'last_enrolled_on' => $row['last_enrolled_on'] === null ? null : (string) $row['last_enrolled_on'],
            'latest_record_on' => (string) $row['latest_record_on'],
            'earliest_on' => (string) $row['earliest_on'],
            'eligible_on' => (string) $row['eligible_on'],
            'checkins' => (int) $row['checkins'],
            'appointments' => (int) $row['appointments'],
            'updates' => (int) $row['updates'],
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @param array<string,array{name:string,institutional_id:?string}> $names
     * @return array<string,mixed>
     */
    private function holdItem(array $row, array $names): array
    {
        $student = $names[(string) $row['student_id']] ?? null;
        return [
            'id' => (string) $row['id'],
            'version' => (int) $row['version'],
            'name' => $student === null || $student['name'] === '' ? null : $student['name'],
            'institutional_id' => $student['institutional_id'] ?? null,
            'placed_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $row['placed_at']),
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function holdResult(array $row): array
    {
        return [
            'hold_id' => (string) $row['id'],
            'state' => (string) $row['state'],
            'version' => (int) $row['version'],
            'placed_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $row['placed_at']),
            'released_at' => $row['released_at'] === null ? null : gmdate('Y-m-d\TH:i:s\Z', (int) $row['released_at']),
        ];
    }

    /** @param array<string,mixed> $basis @return array{checkins:int,appointments:int,updates:int} */
    private function counts(array $basis): array
    {
        return ['checkins' => (int) $basis['checkins'], 'appointments' => (int) $basis['appointments'],
            'updates' => (int) $basis['updates']];
    }

    /** @return array{0:EntityId,1:bool,2:bool} actor, may decide, may hold */
    private function reader(?EntityId $expected = null): array
    {
        $actor = $this->workspace($expected);
        $decide = $this->holds(self::RETENTION, $actor);
        $hold = $this->holds(self::LEGAL_HOLD, $actor);
        if (!$decide && !$hold) {
            throw new AccessDeniedException();
        }
        return [$actor, $decide, $hold];
    }

    private function decider(?EntityId $expected = null): EntityId
    {
        $actor = $this->workspace($expected);
        if ($this->access->requirePermission(self::RETENTION)->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function holder(?EntityId $expected = null): EntityId
    {
        $actor = $this->workspace($expected);
        if ($this->access->requirePermission(self::LEGAL_HOLD)->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    /** Workspace entry and student read, held by the same signed-in staff member throughout. */
    private function workspace(?EntityId $expected): EntityId
    {
        $actor = $this->access->requirePermission(self::DASHBOARD);
        if (
            $this->access->requirePermission(self::STUDENT_READ)->value !== $actor->value
            || ($expected !== null && $expected->value !== $actor->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function holds(string $permission, EntityId $actor): bool
    {
        try {
            return $this->access->requirePermission($permission)->value === $actor->value;
        } catch (AccessDeniedException) {
            return false;
        }
    }

    private function today(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
    }

    private function changed(): string
    {
        return trans('This student\'s advising records changed since they were reviewed. Refresh the list.');
    }

    private function action(string $action): string
    {
        if (!in_array($action, self::ACTIONS, true)) {
            throw new ValidationException([['field' => 'action', 'message' => trans(
                'Choose delete or keep longer.'
            )]]);
        }
        return $action;
    }

    private function keepYears(string $action, int $years): int
    {
        if ($action === 'dispose') {
            return 0;
        }
        if ($years < 1 || $years > self::MAX_KEEP_YEARS) {
            throw new ValidationException([['field' => 'keep_years', 'message' => trans(
                'Choose how many more years to keep them, from 1 to 10.'
            )]]);
        }
        return $years;
    }

    private function reason(#[\SensitiveParameter] string $reason): string
    {
        $reason = trim(preg_replace('/\s+/u', ' ', $reason) ?? '');
        if ($reason === '' || mb_strlen($reason) > 500 || preg_match('/[\x00-\x1F\x7F]/', $reason) === 1) {
            throw new ValidationException([['field' => 'reason', 'message' => trans(
                'Give a reason of up to 500 characters.'
            )]]);
        }
        return $reason;
    }

    /** The proof covers the reviewed version, counts, period and reason hash, never the reason itself. */
    private function revision(int $version, int $years, #[\SensitiveParameter] string $reason, array $basis): string
    {
        return implode(':', [$version, $years, $basis['checkins'], $basis['appointments'], $basis['updates'],
            hash('sha256', $reason)]);
    }

    private function seal(string $purpose, EntityId $operation, #[\SensitiveParameter] string $reason): string
    {
        return $this->sealFor($purpose, $operation, $operation, $reason);
    }

    private function sealFor(
        string $purpose,
        EntityId $record,
        EntityId $operation,
        #[\SensitiveParameter] string $reason,
    ): string {
        return $this->cipher->seal(json_encode([
            'purpose' => $purpose,
            'record' => $record->value,
            'operation' => $operation->value,
            'reason' => $reason,
        ], JSON_THROW_ON_ERROR));
    }

    /** @param array<string,mixed> $row */
    private function open(string $purpose, array $row, string $column): string
    {
        try {
            $data = json_decode($this->cipher->open((string) $row[$column]), true, 3, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return "\0";
        }
        return is_array($data) && ($data['purpose'] ?? null) === $purpose && ($data['record'] ?? null) === $row['id']
        && is_string($data['reason'] ?? null) ? $data['reason'] : "\0";
    }
}
