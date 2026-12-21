<?php

declare(strict_types=1);

namespace Domain\Gradebook\Service;

use DateTimeImmutable;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\Audit\Repository\AuditTrail;
use Domain\Gradebook\ArchivedMarkAttribution;
use Domain\Gradebook\Event\ArchivedMarkAttributionWasVoided;
use Domain\Gradebook\Event\ArchivedMarkWasAttributed;
use Domain\Gradebook\ValueObject\ArchivedMarkAttributionId;
use Domain\Gradebook\Repository\GradebookRepository;
use Domain\Gradebook\ValueObject\AssignmentPoints;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Service\Clock;

use function Codefy\Framework\Helpers\trans;

/** Restricted working records. Never apply today's assignment settings to a removed enrollment. */
final readonly class ClosedAttemptMarks
{
    private const int PAGE = 25;
    private const array KINDS = ['scores', 'attendance', 'unassigned_scores', 'unassigned_attendance'];
    private const array DUTIES = [
        'sis:student:read',
        'sis:registration:manage',
        'sis:gradebook:manage',
        'sis:gradebook:closed',
    ];

    public function __construct(
        private GradebookRepository $marks,
        private RegistrationRepository $registration,
        private EnrollmentLedger $enrollments,
        private InstitutionalCreditLedger $credits,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private HistoricalEventStore $history,
        private HistoricalEventEvidence $evidence,
        private Clock $clock,
    ) {
    }

    /** @return array<string,mixed> */
    public function page(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        string $kind,
        ?EntityId $after = null,
        ?EntityId $mark = null,
        ?int $withdrawalSequence = null,
    ): array {
        $actor = $this->authorize();
        if ($after !== null && $mark !== null) {
            throw new RecordNotFoundException();
        }
        if (!in_array($kind, self::KINDS, true)) {
            throw new RecordNotFoundException();
        }
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $kind,
            $after,
            $mark,
            $withdrawalSequence,
            $actor,
        ): array {
            $unassigned = str_starts_with($kind, 'unassigned_');
            if ($unassigned && $withdrawalSequence !== null) {
                throw new RecordNotFoundException();
            }
            $this->lockForReview($student, $section, $actor);
            $action = $unassigned ? $kind : ($withdrawalSequence === null ? 'removed_' : 'withdrawn_') . $kind;
            $suffix = $mark === null ? '_read' : '_lookup';
            $this->audit->record($actor, 'gradebook.' . $action . $suffix, $enrollment);
            $this->authorize($actor);
            if ($unassigned) {
                $this->verifyArchiveScope($student, $section, $enrollment);
            } elseif ($withdrawalSequence === null) {
                $this->verifyRemoval($student, $section, $enrollment);
            } else {
                $this->verifyWithdrawal($student, $section, $enrollment, $withdrawalSequence, new HistoryReadBudget());
            }
            $scores = str_ends_with($kind, 'scores');
            $limit = $mark === null ? self::PAGE + 2 : 2;
            $rows = $unassigned
                ? $this->marks->unassignedMarks($student, $section, $scores, $limit, $after, $mark)
                : $this->marks->retainedMarks($enrollment, $scores, $limit, $after, $mark);
            if ($after !== null && ($rows[0]['id'] ?? null) !== $after->value) {
                throw new RecordNotFoundException();
            }
            if ($mark !== null && (count($rows) > 1 || ($rows !== [] && $rows[0]['id'] !== $mark->value))) {
                throw new CorruptHistoryException();
            }
            $items = [];
            foreach ($rows as $row) {
                if ($row['student_id'] !== $student->value || $row['section_id'] !== $section->value) {
                    throw new CorruptHistoryException();
                }
                $items[] = $this->mark($row, $scores);
            }
            if ($after !== null) {
                array_shift($items);
            }
            $this->authorize($actor);
            return [
                'student_id' => $student->value,
                'section_id' => $section->value,
                'enrollment_id' => $unassigned ? null : $enrollment->value,
                'review_enrollment_id' => $enrollment->value,
                'kind' => $kind,
                'after' => $after?->value,
                ...($withdrawalSequence === null ? [] : ['withdrawal_sequence' => $withdrawalSequence]),
                ...($mark === null ? [] : ['mark_id' => $mark->value]),
                'items' => array_slice($items, 0, self::PAGE),
                'next_after' => count($items) > self::PAGE ? $items[self::PAGE - 1]['id'] : null,
            ];
        });
    }

    private function lockForReview(EntityId $student, EntityId $section, EntityId $actor): void
    {
        $this->registration->lockStudent($student);
        $this->registration->lockSection($section);
        $this->authorize($actor);
    }

    private function verifyWithdrawal(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        int $sequence,
        HistoryReadBudget $budget,
    ): void {
        $current = $this->registration->enrollment($student, $section);
        if ($current?->id->value !== $enrollment->value || $current->status->value !== 'W') {
            throw new RecordNotFoundException();
        }
        $history = $this->enrollments->summary($enrollment, $budget);
        $last = $history['items'][array_key_last($history['items'])] ?? null;
        if (
            $history['earlier_history_unknown'] || $history['student_id'] !== $student->value
            || $history['section_id'] !== $section->value || $history['status'] !== 'W'
            || ($last['action'] ?? null) !== 'late_drop' || $last['section_sequence'] !== $sequence
        ) {
            throw new RecordNotFoundException();
        }
        $closure = $this->enrollments->withdrawalAtSequence($enrollment, $sequence, $budget);
        $this->credits->verifyWithdrawal($current, $closure, $budget);
    }

    private function verifyRemoval(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
    ): HistoryReadBudget {
        $budget = new HistoryReadBudget();
        $this->verifyRemovedAttempt($student, $section, $enrollment, $budget);
        return $budget;
    }

    /** An authenticated current, withdrawn or early-removed attempt can anchor archive review. */
    private function verifyArchiveScope(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        ?HistoryReadBudget $budget = null,
    ): HistoryReadBudget {
        $budget ??= new HistoryReadBudget();
        $current = $this->registration->enrollment($student, $section);
        if ($current?->id->value !== $enrollment->value) {
            $this->verifyRemovedAttempt($student, $section, $enrollment, $budget);
            return $budget;
        }
        if ($current->status->value === 'W') {
            $history = $this->enrollments->summary($enrollment, $budget);
            $last = $history['items'][array_key_last($history['items'])] ?? null;
            $sequence = $last['section_sequence'] ?? null;
            if (!is_int($sequence) || $sequence < 1) {
                throw new RecordNotFoundException();
            }
            $this->verifyWithdrawal($student, $section, $enrollment, $sequence, $budget);
            return $budget;
        }
        if (!$current->status->isEnrolled()) {
            throw new RecordNotFoundException();
        }
        $history = $this->enrollments->evaluationFacts($enrollment, $student, $budget);
        if (
            $history['earlier_history_unknown'] || $history['facts']['section_id'] !== $section->value
            || $history['facts']['status'] !== $current->status->value
            || $history['facts']['term_id'] !== $current->termId->value
        ) {
            throw new RecordNotFoundException();
        }
        return $budget;
    }

    private function verifyRemovedAttempt(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        HistoryReadBudget $budget,
    ): void {
        [$credit, $root, $facts] = $this->credits->decisionRecord($student, $section, $enrollment, true, $budget);
        if (
            $facts['status'] !== 'D' || ($root->credit()['status'] ?? null) !== 'D'
            || $root->registrationTermId() === null
        ) {
            throw new RecordNotFoundException();
        }
        $closure = $this->enrollments->earlyRemoval(
            $enrollment,
            $student,
            $section,
            new EntityId($root->registrationTermId()),
            $budget,
        );
        $this->credits->verifyEarlyRemoval($credit, $root, $closure, $budget);
    }

    /** Compare working values only. A matching assignment or date cannot identify an earlier enrollment.
     * @return array<string, mixed>
     */
    public function compare(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        string $kind,
        EntityId $mark,
        int $version,
        ?EntityId $current = null,
        ?EntityId $otherRemoved = null,
        ?int $withdrawalSequence = null,
    ): array {
        $actor = $this->authorize();
        if (!in_array($kind, self::KINDS, true)) {
            throw new RecordNotFoundException();
        }
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $kind,
            $mark,
            $version,
            $current,
            $otherRemoved,
            $withdrawalSequence,
            $actor,
        ): array {
            $unassigned = str_starts_with($kind, 'unassigned_');
            $this->lockForReview($student, $section, $actor);
            $budget = $unassigned
                ? $this->verifyArchiveScope($student, $section, $enrollment)
                : $this->verifyRemoval($student, $section, $enrollment);
            $scores = str_ends_with($kind, 'scores');
            if (!$unassigned && $otherRemoved === null && $current === null) {
                throw new ConcurrentModificationException('Choose another enrollment to compare.');
            }
            $rows = $unassigned
                ? $this->marks->unassignedMarks($student, $section, $scores, 2, mark: $mark)
                : $this->marks->retainedMarks($enrollment, $scores, 2, mark: $mark);
            if ($rows === []) {
                throw new ConcurrentModificationException('The earlier mark is unavailable.');
            }
            if (
                count($rows) !== 1 || $rows[0]['id'] !== $mark->value
                || $rows[0]['student_id'] !== $student->value || $rows[0]['section_id'] !== $section->value
            ) {
                throw new CorruptHistoryException();
            }
            $source = $this->mark($rows[0], $scores);
            if ($source['version'] !== $version) {
                throw new ConcurrentModificationException('The earlier mark changed.');
            }
            if ($otherRemoved !== null) {
                if (in_array($otherRemoved->value, [$enrollment->value, $current?->value], true)) {
                    throw new ConcurrentModificationException('Choose distinct enrollment references.');
                }
                $this->verifyRemovedAttempt($student, $section, $otherRemoved, $budget);
            }
            if ($withdrawalSequence !== null) {
                if ($current === null || $current->value === $enrollment->value) {
                    throw new ConcurrentModificationException('Choose the withdrawn enrollment.');
                }
                $this->verifyWithdrawal($student, $section, $current, $withdrawalSequence, $budget);
            } elseif ($current !== null) {
                $active = $this->registration->enrollment($student, $section);
                if (
                    $active === null || !$active->status->isEnrolled() || $current->value !== $active->id->value
                    || $current->value === $enrollment->value
                ) {
                    throw new ConcurrentModificationException('Check the current enrollment reference.');
                }
                $verified = $this->enrollments->evaluationFacts($current, $student, $budget);
                if (
                    $verified['earlier_history_unknown'] || $verified['facts']['section_id'] !== $section->value
                    || $verified['facts']['status'] !== $active->status->value
                    || $verified['facts']['term_id'] !== $active->termId->value
                ) {
                    throw new ConcurrentModificationException('The current attempt could not be verified.');
                }
            }
            $field = $scores ? 'assignment_id' : 'held_on';
            $read = function (EntityId $attempt) use ($scores, $field, $source, $student, $section): ?array {
                $row = $this->marks->matchingMark($attempt, $scores, $source[$field]);
                if ($row === null) {
                    return null;
                }
                if (
                    $row['student_id'] !== $student->value || $row['section_id'] !== $section->value
                    || $row[$field] !== $source[$field]
                ) {
                    throw new CorruptHistoryException();
                }
                return ['enrollment_id' => $attempt->value] + $this->mark($row, $scores);
            };
            $result = [
                'student_id' => $student->value,
                'section_id' => $section->value,
                'review_enrollment_id' => $enrollment->value,
                'current_enrollment_id' => $current?->value,
                ...($withdrawalSequence === null ? [] : ['withdrawal_sequence' => $withdrawalSequence]),
                'other_removed_enrollment_id' => $otherRemoved?->value,
                'kind' => $kind,
                'unassigned' => $unassigned ? $source : null,
                'removed' => $read($enrollment),
                'other_removed' => $otherRemoved === null ? null : $read($otherRemoved),
                'current' => $current === null ? null : $read($current),
            ];
            if (!$unassigned && $result['removed'] !== ['enrollment_id' => $enrollment->value] + $source) {
                throw new CorruptHistoryException();
            }
            if ($unassigned) {
                $stream = $this->attributionStream($mark);
                $saved = $this->loadAttribution($stream, $budget);
                $fingerprint = hash('sha256', json_encode($source, JSON_THROW_ON_ERROR));
                $result['attribution'] = null;
                $result['attribution_operation_id'] = EntityId::generate()->value;
                $result['source_hash'] = $fingerprint;
                $result['attribution_version'] = $saved?->event->playhead() ?? 0;
                if ($saved !== null) {
                    $facts = $saved->event->payload();
                    if (
                        (!$saved->event instanceof ArchivedMarkWasAttributed
                            && !$saved->event instanceof ArchivedMarkAttributionWasVoided)
                        || $facts['student_id'] !== $student->value || $facts['section_id'] !== $section->value
                        || $facts['kind'] !== $kind || $facts['source_hash'] !== $fingerprint
                        || $saved->context->correlation === null
                    ) {
                        throw new CorruptHistoryException();
                    }
                    if ($saved->event instanceof ArchivedMarkWasAttributed) {
                        $result['attribution'] = $this->attributionSummary($facts)
                            + ['operation_id' => $saved->context->correlation->value];
                    }
                }
            }
            $action = $unassigned ? $kind : 'removed_' . $kind;
            $this->audit->record($actor, 'gradebook.' . $action . '_compared', $enrollment);
            if ($otherRemoved !== null) {
                $this->audit->record($actor, 'gradebook.removed_mark_compared', $otherRemoved);
            }
            if ($current !== null) {
                $action = $withdrawalSequence === null ? 'current_mark_compared' : 'withdrawn_mark_compared';
                $this->audit->record($actor, 'gradebook.' . $action, $current);
            }
            $this->authorize($actor);
            return $result;
        });
    }

    /** Record archival ownership without changing the working mark or any posted grade. */
    public function attribute(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        string $kind,
        EntityId $mark,
        int $version,
        EntityId $operation,
        string $sourceHash,
        #[\SensitiveParameter] string $evidence,
        #[\SensitiveParameter] string $reason,
        bool $verified,
        int $expectedAttribution = 0,
        ?EntityId $target = null,
    ): array {
        return $this->attribution(
            $student,
            $section,
            $enrollment,
            $kind,
            $mark,
            $version,
            $operation,
            $sourceHash,
            $evidence,
            $reason,
            $verified,
            $expectedAttribution,
            $target,
            true,
        );
    }

    /**
     * The attribution attribute() recorded under this operation, in the shape it returned. It repeats
     * attribute's checks under the same locks, including the unchanged archived source, and records nothing.
     *
     * @return array<string,mixed>
     */
    public function attributed(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        string $kind,
        EntityId $mark,
        int $version,
        EntityId $operation,
        string $sourceHash,
        #[\SensitiveParameter] string $evidence,
        #[\SensitiveParameter] string $reason,
        bool $verified,
        int $expectedAttribution = 0,
        ?EntityId $target = null,
    ): array {
        return $this->attribution(
            $student,
            $section,
            $enrollment,
            $kind,
            $mark,
            $version,
            $operation,
            $sourceHash,
            $evidence,
            $reason,
            $verified,
            $expectedAttribution,
            $target,
            false,
        );
    }

    /** @return array<string,mixed> */
    private function attribution(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        string $kind,
        EntityId $mark,
        int $version,
        EntityId $operation,
        string $sourceHash,
        #[\SensitiveParameter] string $evidence,
        #[\SensitiveParameter] string $reason,
        bool $verified,
        int $expectedAttribution,
        ?EntityId $target,
        bool $record,
    ): array {
        $actor = $this->authorize();
        if (!in_array($kind, ['unassigned_scores', 'unassigned_attendance'], true)) {
            throw new RecordNotFoundException();
        }
        if (
            !$verified || !ArchivedMarkAttribution::validText($evidence, 200)
            || !ArchivedMarkAttribution::validText($reason, 1000)
        ) {
            throw new ValidationException([['field' => 'verified', 'message' => trans(
                'Verify the archival evidence and enter its reference and the reason for attribution.'
            )]]);
        }
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $kind,
            $mark,
            $version,
            $operation,
            $sourceHash,
            $evidence,
            $reason,
            $actor,
            $expectedAttribution,
            $target,
            $record,
        ): array {
            $this->lockForReview($student, $section, $actor);
            $budget = $this->verifyArchiveScope($student, $section, $enrollment);
            $scores = $kind === 'unassigned_scores';
            $source = $this->archivedSource($student, $section, $mark, $scores);
            $fingerprint = hash('sha256', json_encode($source, JSON_THROW_ON_ERROR));
            if ($source['version'] !== $version || !hash_equals($fingerprint, $sourceHash)) {
                throw new ConcurrentModificationException(trans('The archived mark changed. Review the evidence again.'));
            }
            $stream = $this->attributionStream($mark);
            $facts = [
                'mark_id' => $mark->value, 'student_id' => $student->value, 'section_id' => $section->value,
                'enrollment_id' => $enrollment->value, 'kind' => $kind,
                'source_hash' => $fingerprint,
                'evidence_reference' => $evidence, 'reason' => $reason,
                ...($target === null ? [] : ['target_operation_id' => $target->value]),
            ];
            $current = $this->loadAttribution($stream, $budget);
            $operationEvents = $this->evidence->operationEvents($operation);
            $saved = $operationEvents[0] ?? null;
            $eventClass = $target === null ? ArchivedMarkWasAttributed::class : ArchivedMarkAttributionWasVoided::class;
            if ($operationEvents === null && !$record) {
                throw new RecordNotFoundException(trans('This attribution was not recorded.'));
            }
            if ($operationEvents === null) {
                $currentVersion = $current?->event->playhead() ?? 0;
                $latestFacts = $current?->event->payload();
                if (
                    $currentVersion !== $expectedAttribution
                    || ($current !== null && ($latestFacts['student_id'] !== $student->value
                        || $latestFacts['section_id'] !== $section->value || $latestFacts['kind'] !== $kind
                        || $latestFacts['source_hash'] !== $fingerprint))
                    || ($target === null && $current !== null && !$current->event instanceof ArchivedMarkAttributionWasVoided)
                    || ($target !== null && (!$current?->event instanceof ArchivedMarkWasAttributed
                        || $current->context->correlation?->value !== $target->value
                        || $latestFacts['enrollment_id'] !== $enrollment->value))
                ) {
                    throw new ConcurrentModificationException(trans('The attribution changed. Review the current decision.'));
                }
                $this->history->append(
                    $stream,
                    $operation,
                    $currentVersion,
                    new EventContext($actor, $this->clock->now(), $operation, reason: $reason),
                    [$eventClass::occur($stream->aggregateId, $facts, [
                        '__aggregate_type' => $stream->type,
                    ])->withPlayhead($currentVersion + 1)]
                );
                $this->audit->record(
                    $actor,
                    $target === null ? 'gradebook.archived_mark_attributed' : 'gradebook.archived_attribution_voided',
                    $enrollment
                );
                $this->authorize($actor);
                $this->verifyArchiveScope($student, $section, $enrollment, $budget);
                if ($this->archivedSource($student, $section, $mark, $scores) !== $source) {
                    throw new ConcurrentModificationException(trans('The archived mark changed. Review the evidence again.'));
                }
                $current = $this->loadAttribution($stream, $budget);
                if ($current?->event->playhead() !== $currentVersion + 1) {
                    throw new ConcurrentModificationException(trans('The attribution changed. Review the current decision.'));
                }
                $operationEvents = $this->evidence->operationEvents($operation);
                $saved = $operationEvents[0] ?? null;
            }
            if (
                $saved === null || count($operationEvents) !== 1 || !$saved->event instanceof $eventClass
                || !$saved->event->aggregateId()->equals($stream->aggregateId)
                || $saved->event->playhead() !== $expectedAttribution + 1
                || $current === null || $current->event->playhead() < $saved->event->playhead()
                || $saved->context->correlation?->value !== $operation->value
                || $saved->context->actor?->value !== $actor->value
                || array_diff_assoc($facts, $saved->event->payload()) !== []
            ) {
                throw new ConcurrentModificationException(trans('A different attribution is already recorded for this mark.'));
            }
            $this->authorize($actor);
            $budget->checkTime();
            return $this->attributionSummary($saved->event->payload()) + [
                'operation_id' => $operation->value,
                'status' => $target === null ? 'attributed' : 'voided',
                'version' => $saved->event->playhead(),
                'current_version' => $current->event->playhead(),
            ];
        });
    }

    public function attributionReceipt(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        string $kind,
        EntityId $mark,
        EntityId $operation,
    ): array {
        $actor = $this->authorize();
        if (!in_array($kind, ['unassigned_scores', 'unassigned_attendance'], true)) {
            throw new RecordNotFoundException();
        }
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $kind,
            $mark,
            $operation,
            $actor,
        ): array {
            $this->lockForReview($student, $section, $actor);
            $this->audit->record($actor, 'gradebook.archived_attribution_receipt_read', $enrollment);
            $this->authorize($actor);
            $budget = $this->verifyArchiveScope($student, $section, $enrollment);
            $events = $this->evidence->operationEvents($operation);
            $stored = $events[0] ?? null;
            if (
                $stored === null || count($events) !== 1 || $stored->context->actor?->value !== $actor->value
                || (!$stored->event instanceof ArchivedMarkWasAttributed
                    && !$stored->event instanceof ArchivedMarkAttributionWasVoided)
                || $stored->context->correlation?->value !== $operation->value
            ) {
                throw new RecordNotFoundException();
            }
            $facts = $stored->event->payload();
            if (
                $facts['student_id'] !== $student->value || $facts['section_id'] !== $section->value
                || $facts['enrollment_id'] !== $enrollment->value || $facts['mark_id'] !== $mark->value
                || $facts['kind'] !== $kind
            ) {
                throw new RecordNotFoundException();
            }
            $stream = $this->attributionStream($mark);
            $current = $this->loadAttribution($stream, $budget);
            if (
                $current === null || !$stored->event->aggregateId()->equals($stream->aggregateId)
                || $current->event->playhead() < $stored->event->playhead()
            ) {
                throw new CorruptHistoryException();
            }
            $this->authorize($actor);
            $budget->checkTime();
            return $this->attributionSummary($facts) + [
                'operation_id' => $operation->value,
                'recorded_at' => $stored->recordedAt->format(DATE_ATOM),
                'status' => $stored->event instanceof ArchivedMarkWasAttributed ? 'attributed' : 'voided',
                'version' => $stored->event->playhead(),
                'current_version' => $current->event->playhead(),
            ];
        });
    }

    private function loadAttribution(StreamReference $stream, HistoryReadBudget $budget): ?StoredEvent
    {
        $record = ArchivedMarkAttribution::root($stream->aggregateId);
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            foreach ($page->events as $event) {
                $record->accept($event);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($record->playhead() !== $page->throughVersion) {
            throw new CorruptHistoryException();
        }
        return $record->last();
    }

    private function attributionStream(EntityId $mark): StreamReference
    {
        return new StreamReference(new ArchivedMarkAttributionId($mark->value), 'archived_mark_attribution');
    }

    private function attributionSummary(#[\SensitiveParameter] array $facts): array
    {
        return array_intersect_key($facts, array_flip(['mark_id', 'student_id', 'section_id', 'enrollment_id', 'kind']));
    }

    private function authorize(?EntityId $actor = null): EntityId
    {
        $actor ??= $this->access->authenticatedUserId();
        foreach (self::DUTIES as $duty) {
            if ($this->access->requirePermission($duty)->value !== $actor->value) {
                throw new AccessDeniedException();
            }
        }
        return $actor;
    }

    private function number(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || (string) (int) $value !== (string) $value || $value < 0) {
            throw new CorruptHistoryException();
        }
        return (int) $value;
    }

    /** @return array<string,mixed> */
    private function mark(array $row, bool $scores): array
    {
        $item = ['id' => new EntityId($row['id'])->value, 'version' => $this->number($row['version'])];
        if ($item['version'] < 1) {
            throw new CorruptHistoryException();
        }
        if ($scores) {
            $earned = $row['earned_hundredths'] === null ? null : $this->number($row['earned_hundredths']);
            if (
                $earned > AssignmentPoints::LIMIT
                || !in_array($row['excused'], [0, 1, '0', '1', true, false], true)
            ) {
                throw new CorruptHistoryException();
            }
            return $item + [
                'assignment_id' => new EntityId($row['assignment_id'])->value,
                'earned_hundredths' => $earned,
                'excused' => (bool) $row['excused'],
            ];
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $row['held_on']);
        if (
            !$date || $date->format('Y-m-d') !== $row['held_on']
            || !in_array($row['status'], ['present', 'absent', 'late', 'excused'], true)
        ) {
            throw new CorruptHistoryException();
        }
        return $item + ['held_on' => $row['held_on'], 'status' => $row['status']];
    }

    private function archivedSource(EntityId $student, EntityId $section, EntityId $mark, bool $scores): array
    {
        $rows = $this->marks->unassignedMarks($student, $section, $scores, 2, mark: $mark);
        if (
            count($rows) !== 1 || $rows[0]['id'] !== $mark->value
            || $rows[0]['student_id'] !== $student->value || $rows[0]['section_id'] !== $section->value
        ) {
            throw new RecordNotFoundException();
        }
        return $this->mark($rows[0], $scores);
    }
}
