<?php

declare(strict_types=1);

namespace Domain\Admissions\Service;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Admissions\Repository\AdmissionDocumentRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Admissions\Repository\DocumentRetentionReviewRepository;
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
use Throwable;

use function Codefy\Framework\Helpers\trans;

/**
 * Uploaded document retention review. A person's uploaded admissions documents are kept for the institution's
 * period: years after the latest admissions decision for someone who never enrolled, or years after the last
 * enrollment for a student, measured from the later of that date and the newest upload. A scheduled scan then lists
 * the person for staff review; nothing is ever deleted automatically. Staff approve removal or keep the documents
 * longer, each after review with a reason. Removal goes through the existing document disposal: each file's
 * identifying metadata is replaced by an encrypted receipt and the document worker deletes the stored bytes (local
 * or S3). Case and person holds, per-file holds, a later per-file deadline and recorded decision evidence keep a file.
 * Admissions decisions, enrollments and academic records are never touched here.
 */
final readonly class DocumentRetentionReview
{
    public const int DEFAULT_APPLICANT_YEARS = 3;
    public const int DEFAULT_STUDENT_YEARS = 5;
    public const int MIN_YEARS = 1;
    public const int MAX_YEARS = 50;
    public const int MAX_KEEP_YEARS = 10;
    public const int PAGE = 25;
    private const string DASHBOARD = 'admin:dashboard';
    private const string MANAGE = 'sis:admissions:manage';
    private const string RETAIN = 'sis:admissions:documents:retain';
    private const array ACTIONS = ['dispose', 'keep'];
    /** Files the worker is not working on. A file still being scanned waits for the next review. */
    private const array SETTLED = ['ready', 'rejected', 'quarantined'];

    public function __construct(
        private DocumentRetentionReviewRepository $records,
        private AdmissionDocumentRepository $documents,
        private AdmissionsRepository $admissions,
        private AdmissionDocumentContent $content,
        private AdmissionDecisionLedger $decisions,
        private AdmissionDocumentHoldService $holds,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
        private MessageCipher $cipher,
    ) {
    }

    /**
     * Examine a bounded batch of people with uploaded documents, continuing where the last run stopped. People past
     * retention with at least one removable document are listed for review; listings that no longer apply are
     * removed. Deletes no document and writes no history.
     *
     * @return array{examined:int,queued:int,removed:int,wrapped:bool}
     */
    public function scan(int $limit): array
    {
        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException('Choose a batch size from 1 to 500.');
        }
        $policy = $this->records->policy();
        $people = $this->records->peopleWithDocuments($policy['scan_after'], $limit);
        $today = $this->today();
        $queued = 0;
        $removed = 0;
        foreach ($people as $id) {
            $person = new EntityId($id);
            [$q, $r] = $this->transactions->run(fn (): array => $this->list($person, $today, $policy));
            $queued += $q;
            $removed += $r;
        }
        $wrapped = count($people) < $limit;
        $this->records->saveScanCursor($wrapped ? null : end($people));
        return ['examined' => count($people), 'queued' => $queued, 'removed' => $removed, 'wrapped' => $wrapped];
    }

    /**
     * The retention periods and one page of people waiting for review. Opening the list is audited.
     *
     * @return array<string,mixed>
     */
    public function page(?string $cursor = null): array
    {
        $actor = $this->authorize();
        $after = null;
        if ($cursor !== null) {
            if (preg_match('/\A(\d{4}-\d{2}-\d{2})\.([0-9A-HJKMNP-TV-Z]{26})\z/', $cursor, $m) !== 1) {
                throw new ValidationException([['field' => 'after', 'message' => trans('Start the list again.')]]);
            }
            $after = ['eligible_on' => $m[1], 'id' => $m[2]];
        }
        $policy = $this->records->policy();
        $rows = $this->records->pending($after, self::PAGE + 1);
        $next = null;
        if (count($rows) > self::PAGE) {
            $rows = array_slice($rows, 0, self::PAGE);
            $last = $rows[self::PAGE - 1];
            $next = $last['eligible_on'] . '.' . $last['id'];
        }
        $names = $this->records->people(array_values(array_unique(array_map(
            static fn (array $row): string => (string) $row['person_id'],
            $rows,
        ))));
        $result = [
            'policy' => [
                'applicant_years' => $policy['applicant_years'],
                'student_years' => $policy['student_years'],
                'version' => $policy['version'],
                'updated_at' => $policy['updated_at'] > 0 ? gmdate('Y-m-d\TH:i:s\Z', $policy['updated_at']) : null,
            ],
            'queue' => array_map(fn (array $row): array => [
                ...$this->item($row, $names),
                'can_dispose' => !$this->releasedHoldBy(new EntityId((string) $row['person_id']), $actor),
            ], $rows),
            'next' => $next,
            'max_keep_years' => self::MAX_KEEP_YEARS,
            'today' => $this->today(),
        ];
        $this->audit->record($actor, 'admissions.document_retention_read', new EntityId(self::policyId()));
        $this->authorize($actor);
        return $result;
    }

    /** Change both retention periods. They apply to the next scan and to every later approval. */
    public function savePolicy(int $applicantYears, int $studentYears, int $version): void
    {
        $actor = $this->authorize();
        foreach (['applicant_years' => $applicantYears, 'student_years' => $studentYears] as $field => $years) {
            if ($years < self::MIN_YEARS || $years > self::MAX_YEARS) {
                throw new ValidationException([['field' => $field, 'message' => trans(
                    'Choose a whole number of years from 1 to 50.'
                )]]);
            }
        }
        $this->transactions->run(function () use ($actor, $applicantYears, $studentYears, $version): void {
            $current = $this->records->policy(true);
            if (
                $current['version'] !== $version || !$this->records->savePolicy(
                    $applicantYears,
                    $studentYears,
                    $version,
                    $actor,
                    $this->clock->now()->getTimestamp(),
                )
            ) {
                throw new ConcurrentModificationException(trans(
                    'The retention periods changed since you opened them. Refresh and try again.'
                ));
            }
            $this->audit->record($actor, 'admissions.document_retention_policy_changed', new EntityId(
                self::policyId()
            ));
            $this->authorize($actor);
        });
    }

    /**
     * Check a proposed removal or keep against the person's documents as they are now and issue a short-lived
     * proof. Reviewing changes no document.
     *
     * @return array<string,mixed>
     */
    public function review(EntityId $queue, int $version, string $action, string $reason, int $years = 0): array
    {
        $actor = $this->authorize();
        $action = $this->action($action);
        $reason = $this->reason($reason);
        $years = $this->keepYears($action, $years);
        return $this->transactions->run(function () use ($actor, $queue, $version, $action, $reason, $years): array {
            [$row, $result] = $this->current($queue, $version, false);
            $releaser = $this->releasedHoldBy(new EntityId((string) $row['person_id']), $actor);
            if ($action === 'dispose' && $releaser) {
                throw $this->separated();
            }
            $operation = EntityId::generate();
            $token = $this->proof->issue(
                'document-retention',
                $action,
                $queue,
                $actor,
                $operation,
                $this->revision($version, $years, $reason, $result['removable']),
            );
            $this->audit->record($actor, 'admissions.document_retention_reviewed', new EntityId(
                (string) $row['person_id']
            ));
            $names = $this->records->people([(string) $row['person_id']]);
            $this->authorize($actor);
            return [
                'operation_id' => $operation->value,
                'review_token' => $token,
                'action' => $action,
                'keep_years' => $years,
                'item' => [...$this->item([...$row, ...$this->fields($result)], $names), 'can_dispose' => !$releaser],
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
        $actor = $this->authorize();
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
            [$row, $result] = $this->current($queue, $version, true);
            $this->proof->validate(
                $token,
                'document-retention',
                $action,
                $queue,
                $actor,
                $operation,
                $this->revision($version, $years, $reason, $result['removable']),
            );
            $person = new EntityId((string) $row['person_id']);
            if ($action === 'dispose' && $this->releasedHoldBy($person, $actor)) {
                throw $this->separated();
            }
            $policy = $this->records->policy();
            $now = $this->clock->now()->getTimestamp();
            $removed = 0;
            if ($action === 'dispose') {
                foreach ($result['removable'] as $document) {
                    $this->remove($person, new EntityId($document), $operation, $reason, $actor);
                    $removed++;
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
            $basis = $result['basis'];
            $this->records->recordDecision([
                'id' => $operation->value,
                'queue_id' => $queue->value,
                'person_id' => $person->value,
                'action' => $action,
                'actor_id' => $actor->value,
                'queue_version' => $version,
                'decided_at' => $now,
                'basis' => $basis['basis'],
                'documents' => $basis['documents'],
                'removed' => $removed,
                'earliest_upload_on' => $basis['earliest_upload_on'],
                'latest_upload_on' => $basis['latest_upload_on'],
                'last_enrolled_on' => $basis['last_enrolled_on'],
                'decided_on' => $basis['decided_on'],
                'keep_years' => $years,
                'applicant_years' => $policy['applicant_years'],
                'student_years' => $policy['student_years'],
                'sealed_reason' => $this->seal($operation, $reason),
            ]);
            $this->audit->record(
                $actor,
                'admissions.documents_retention_' . ($action === 'dispose' ? 'disposed' : 'kept'),
                $person,
            );
            $this->authorize($actor);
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
        $actor = $this->authorize();
        $action = $this->action($action);
        $years = $this->keepYears($action, $years);
        $receipt = $this->records->decision($operation) ?? throw new RecordNotFoundException();
        $this->matches($receipt, $actor, $queue, $version, $action, $this->reason($reason), $years);
        $this->authorize($actor);
        return [
            'operation_id' => $operation->value,
            'queue_id' => $queue->value,
            'action' => (string) $receipt['action'],
            'documents' => (int) $receipt['documents'],
            'removed' => (int) $receipt['removed'],
            'keep_years' => (int) $receipt['keep_years'],
            'recorded_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $receipt['decided_at']),
        ];
    }

    public static function policyId(): string
    {
        return '00000000000000000000000000';
    }

    /**
     * Whether the person's documents are past retention now, what it was measured from, and which documents may be
     * removed. A person with an open application, current enrollment or an unverifiable decision is never eligible.
     *
     * @param array{applicant_years:int,student_years:int} $policy
     * @return array{eligible:bool,why:?string,eligible_on:?string,basis:array<string,mixed>,removable:list<string>}
     */
    public function evaluate(EntityId $person, string $today, array $policy): array
    {
        $rows = $this->records->documents($person);
        $enrollment = $this->records->enrollment($person, $today);
        $student = $enrollment['last_enrolled_on'] !== null;
        $uploads = array_map(static fn (array $row): string => substr((string) $row['created_at'], 0, 10), $rows);
        $basis = [
            'basis' => $student ? 'student' : 'applicant',
            'last_enrolled_on' => $enrollment['last_enrolled_on'],
            'decided_on' => null,
            'latest_upload_on' => $uploads === [] ? '' : max($uploads),
            'earliest_upload_on' => $uploads === [] ? '' : min($uploads),
            'documents' => count($rows),
            'removable' => 0,
        ];
        $result = static function (?string $why, ?string $on = null, array $removable = []) use (&$basis): array {
            return ['eligible' => $why === null, 'why' => $why, 'eligible_on' => $on,
                'basis' => [...$basis, 'removable' => count($removable)], 'removable' => $removable];
        };
        if ($rows === []) {
            return $result('none');
        }
        if ($enrollment['enrolled_now']) {
            return $result('enrolled');
        }
        $applications = [];
        foreach ($this->records->applications($person) as $row) {
            if ($row['status'] === 'submitted') {
                return $result('open');
            }
            try {
                $application = $this->admissions->application(new EntityId($row['id']));
                $at = $this->decisions->current($application)['effective_at'];
            } catch (Throwable) {
                $at = null;
            }
            if (!is_string($at) || preg_match('/\A\d{4}-\d{2}-\d{2}/', $at) !== 1) {
                // Without a recorded decision date nothing can be measured, so the documents stay.
                return $result('unverified');
            }
            $applications[$row['id']] = $application;
            $day = new DateTimeImmutable($at)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
            $basis['decided_on'] = max($basis['decided_on'] ?? '', $day);
        }
        $from = max(array_filter([$basis['last_enrolled_on'], $basis['decided_on'], $basis['latest_upload_on']]));
        $years = $student ? $policy['student_years'] : $policy['applicant_years'];
        $eligibleOn = new DateTimeImmutable($from, new DateTimeZone('UTC'))->modify('+' . $years . ' years')
            ->format('Y-m-d');
        if ($eligibleOn > $today) {
            return $result('retention', $eligibleOn);
        }
        $removable = [];
        foreach ($rows as $row) {
            if ($this->removable($row, $person, $applications)) {
                $removable[] = (string) $row['id'];
            }
        }
        return $removable === [] ? $result('protected', $eligibleOn) : $result(null, $eligibleOn, $removable);
    }

    /**
     * A file may be removed when it is settled, has no file, case or person hold, its own deadline has passed and it
     * is not recorded admissions-decision evidence.
     *
     * @param array<string,mixed> $row
     * @param array<string,\Domain\Admissions\AdmissionApplication> $applications
     */
    private function removable(array $row, EntityId $person, array $applications): bool
    {
        $application = $applications[(string) $row['application_id']] ?? null;
        if (
            $application === null || $application->personId->value !== $person->value
            || !in_array($row['status'], self::SETTLED, true) || (int) $row['held'] !== 0
            || (string) $row['expires_at'] > $this->at()
        ) {
            return false;
        }
        try {
            $meta = $this->content->metadata($row);
            return ($meta['evidence_decisions'] ?? []) === []
            && !$this->holds->blocks($person, $application->id)
            && !$this->decisions->retainsDocument($application, new EntityId((string) $row['id']));
        } catch (Throwable) {
            // Unreadable protected metadata needs institutional review, not removal.
            return false;
        }
    }

    /** Approve one file's disposal exactly as the per-file flow does; the document worker deletes the bytes. */
    private function remove(
        EntityId $person,
        EntityId $id,
        EntityId $operation,
        #[\SensitiveParameter] string $reason,
        EntityId $actor,
    ): void {
        $this->documents->lock($id);
        $row = $this->documents->find($id);
        if ($row === null || $row['person_id'] !== $person->value) {
            throw new ConcurrentModificationException($this->changed());
        }
        $source = $this->content->metadata($row);
        $application = new EntityId((string) $row['application_id']);
        $meta = ['document_id' => $id->value, 'application_id' => $application->value,
            'receipt' => hash('sha256', 'document-retention:' . $operation->value), 'reason' => $reason,
            'upload_fingerprint' => $source['upload_fingerprint'], 'actor' => $actor->value, 'at' => $this->at(),
            'retention_review' => $operation->value];
        $this->documents->change($id, (int) $row['version'], $this->content->changes(
            $row,
            ['status' => 'purging', 'scan_token' => null],
            $meta,
        ));
        $this->audit->record($actor, 'admissions.document_disposal_approved', $id);
    }

    /**
     * @param array{applicant_years:int,student_years:int,version:int,updated_at:int,scan_after:?string} $policy
     * @return array{0:int,1:int} queued, removed
     */
    private function list(EntityId $person, string $today, array $policy): array
    {
        $result = $this->evaluate($person, $today, $policy);
        $row = $this->records->queuedFor($person);
        if (!$result['eligible']) {
            return [0, $row !== null && $row['state'] === 'pending' ? $this->records->removePending($person) : 0];
        }
        if ($row !== null && $row['state'] === 'kept' && (string) $row['keep_until'] > $today) {
            return [0, 0];
        }
        $fields = ['state' => 'pending', ...$this->fields($result), 'keep_until' => null];
        if ($row === null) {
            $this->records->saveQueued(['id' => EntityId::generate()->value, 'person_id' => $person->value,
                'version' => 1, 'queued_at' => $this->clock->now()->getTimestamp(), ...$fields]);
            return [1, 0];
        }
        $want = array_map(static fn (mixed $v): mixed => is_int($v) ? (string) $v : $v, $fields);
        $have = array_map(
            static fn (mixed $v): mixed => is_int($v) ? (string) $v : $v,
            array_intersect_key($row, $fields),
        );
        ksort($want);
        ksort($have);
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

    /** @param array<string,mixed> $result @return array<string,mixed> */
    private function fields(array $result): array
    {
        $b = $result['basis'];
        return [
            'basis' => $b['basis'],
            'last_enrolled_on' => $b['last_enrolled_on'],
            'decided_on' => $b['decided_on'],
            'latest_upload_on' => $b['latest_upload_on'],
            'earliest_upload_on' => $b['earliest_upload_on'],
            'eligible_on' => (string) $result['eligible_on'],
            'documents' => (int) $b['documents'],
            'removable' => (int) $b['removable'],
        ];
    }

    /**
     * The listed row, re-checked against the documents as they are now. With $lock, the canonical person is locked
     * first, the same order holds and the document worker use.
     *
     * @return array{0:array<string,mixed>,1:array<string,mixed>}
     */
    private function current(EntityId $queue, int $version, bool $lock): array
    {
        $gone = fn (): RecordNotFoundException => new RecordNotFoundException(trans(
            'This person is no longer waiting for review.'
        ));
        $row = $this->records->queued($queue) ?? throw $gone();
        $person = new EntityId((string) $row['person_id']);
        if ($lock) {
            $this->admissions->lockPerson($person);
            $row = $this->records->queued($queue, true) ?? throw $gone();
        }
        if ($row['state'] !== 'pending' || (int) $row['version'] !== $version) {
            throw new ConcurrentModificationException($this->changed());
        }
        $result = $this->evaluate($person, $this->today(), $this->records->policy());
        if (!$result['eligible']) {
            // Enrolled or applied again, a hold, a newer upload or a longer period since the scan listed the person.
            throw new ConcurrentModificationException(trans(
                'These documents are no longer ready for removal. Refresh the list.'
            ));
        }
        if (
            $result['basis']['documents'] !== (int) $row['documents']
            || count($result['removable']) !== (int) $row['removable']
        ) {
            throw new ConcurrentModificationException($this->changed());
        }
        return [$row, $result];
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
            || !hash_equals($this->open($receipt), $reason)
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
        $person = $names[(string) $row['person_id']] ?? null;
        $day = static fn (mixed $value): ?string => $value === null || $value === '' ? null : (string) $value;
        return [
            'id' => (string) $row['id'],
            'version' => (int) $row['version'],
            'person_id' => (string) $row['person_id'],
            'name' => $person === null || $person['name'] === '' ? null : $person['name'],
            'institutional_id' => $person['institutional_id'] ?? null,
            'basis' => (string) $row['basis'],
            'last_enrolled_on' => $day($row['last_enrolled_on']),
            'decided_on' => $day($row['decided_on']),
            'latest_upload_on' => (string) $row['latest_upload_on'],
            'earliest_upload_on' => (string) $row['earliest_upload_on'],
            'eligible_on' => (string) $row['eligible_on'],
            'documents' => (int) $row['documents'],
            'removable' => (int) $row['removable'],
        ];
    }

    /** Workspace entry, admissions management and the protected document retention duty, held by one signed-in staff member. */
    private function authorize(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission(self::DASHBOARD);
        if (
            $this->access->requirePermission(self::MANAGE)->value !== $actor->value
            || $this->access->requirePermission(self::RETAIN)->value !== $actor->value
            || ($expected !== null && $expected->value !== $actor->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function today(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
    }

    private function at(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }

    /**
     * Separation of duties, as in advising retention: whoever released this person's most recent person hold, or the
     * most recent case hold on any of their applications, cannot also approve removing the documents. Keeping them
     * longer stays allowed. The screen and the server use this same check.
     */
    private function releasedHoldBy(EntityId $person, EntityId $actor): bool
    {
        foreach ($this->records->applications($person) as $row) {
            if ($this->holds->releasedBy($person, new EntityId((string) $row['id']), $actor)) {
                return true;
            }
        }
        return false;
    }

    private function separated(): AccessDeniedException
    {
        return new AccessDeniedException(trans(
            'You released a document hold for this person, so another person must approve removing the documents.'
        ));
    }

    private function changed(): string
    {
        return trans('This person\'s documents changed since they were reviewed. Refresh the list.');
    }

    private function action(string $action): string
    {
        if (!in_array($action, self::ACTIONS, true)) {
            throw new ValidationException([['field' => 'action', 'message' => trans(
                'Choose remove or keep longer.'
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

    /**
     * The proof covers the reviewed version, keep period, the exact files to remove and the reason hash, never the
     * reason itself.
     *
     * @param list<string> $removable
     */
    private function revision(int $version, int $years, #[\SensitiveParameter] string $reason, array $removable): string
    {
        sort($removable);
        return implode(':', [$version, $years, hash('sha256', implode(',', $removable)), hash('sha256', $reason)]);
    }

    private function seal(EntityId $operation, #[\SensitiveParameter] string $reason): string
    {
        return $this->cipher->seal(json_encode([
            'purpose' => 'admissions.document_retention.decision',
            'record' => $operation->value,
            'reason' => $reason,
        ], JSON_THROW_ON_ERROR));
    }

    /** @param array<string,mixed> $row */
    private function open(array $row): string
    {
        try {
            $data = json_decode($this->cipher->open((string) $row['sealed_reason']), true, 3, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return "\0";
        }
        return is_array($data) && ($data['purpose'] ?? null) === 'admissions.document_retention.decision'
        && ($data['record'] ?? null) === $row['id'] && is_string($data['reason'] ?? null) ? $data['reason'] : "\0";
    }
}
