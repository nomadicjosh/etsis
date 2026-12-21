<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Service;

use Domain\AcademicRecord\Event\ArchivedRegisteredCreditsWereCorrected;
use Domain\AcademicRecord\RemovedAttemptArchive;
use Domain\AcademicRecord\Repository\AcademicCreditRepository;
use Domain\AcademicRecord\ValueObject\RegisteredCreditCorrection;
use Domain\AcademicRecord\ValueObject\RemovedAttemptArchiveId;
use Domain\Audit\Repository\AuditTrail;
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
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

final readonly class RemovedAttemptCorrectionService
{
    private const string REVIEW = 'removed-attempt-registered-credits';

    public function __construct(
        private InstitutionalCreditLedger $credits,
        private EnrollmentLedger $enrollments,
        private AcademicCreditRepository $records,
        private HistoricalEventStore $history,
        private HistoricalEventEvidence $evidence,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private ReviewProof $proofs,
    ) {
    }

    public function view(EntityId $student, EntityId $section, EntityId $enrollment): array
    {
        $actor = $this->authorize();
        return $this->transactions->run(function () use ($student, $section, $enrollment, $actor): array {
            $this->lock($student, $section, $actor);
            [$source, $effectiveAt, $archive] = $this->state($student, $section, $enrollment, $this->budget());
            $this->authorize($actor);
            return $this->archiveSummary($source, $effectiveAt, $archive);
        });
    }

    private function archiveSummary(
        array $source,
        \DateTimeImmutable $effectiveAt,
        RemovedAttemptArchive $archive,
    ): array {
        return [
            'student_id' => $source['student_id'],
            'section_id' => $source['section_id'],
            'enrollment_id' => $source['enrollment_id'],
            'registered_milli_at_removal' => $source['registered_milli_at_removal'],
            'archived_registered_milli' => $archive->registeredMilli() ?? $source['registered_milli_at_removal'],
            'removed_at' => $effectiveAt->format(DATE_ATOM),
            'expected_version' => $archive->playhead(),
        ];
    }

    /** Compare two explicit references in section seat order, without touching either academic award. */
    public function compare(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        EntityId $later,
        bool $laterRemoved = false,
    ): array {
        $actor = $this->authorize();
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $later,
            $laterRemoved,
            $actor,
        ): array {
            $this->lock($student, $section, $actor);
            $budget = $this->budget();
            [$source, $removedAt, $archive, , $original, $closure, $firstRegistration] = $this->state(
                $student,
                $section,
                $enrollment,
                $budget
            );
            $mapping = $this->records->forEnrollment($later);
            if (
                $later->value === $enrollment->value || ($mapping['student_id'] ?? null) !== $student->value
                || $mapping['section_id'] !== $section->value
            ) {
                throw new RecordNotFoundException();
            }
            if ($laterRemoved) {
                [$second, $date, $corrections, , $replacement, $secondClosure, $registration] = $this->state(
                    $student,
                    $section,
                    $later,
                    $budget,
                );
                $comparison = ['later_archive' => $this->archiveSummary($second, $date, $corrections)];
            } else {
                $registration = $this->enrollments->recordedRegistration($later, $student, $section, $budget);
                if ($registration->facts()['status'] === 'D') {
                    throw new RecordNotFoundException();
                }
                [, $replacement, $facts] = $this->credits->decisionRecord($student, $section, $later, false, $budget);
                if ($facts['source_id'] !== $later->value || $facts['student_id'] !== $student->value) {
                    throw new CorruptHistoryException();
                }
                $comparison = [
                    'later_registered_milli' => $replacement->registeredCredits()['attempted_milli'] ?? null,
                    'later_attempted_milli' => $facts['attempted_milli'],
                    'later_completed_milli' => $facts['completed_milli'],
                ];
            }
            if ($replacement->provenance() !== 'registration') {
                throw new RecordNotFoundException();
            }
            $removedSequence = $closure->event->payload()['seat']['sequence'] ?? null;
            $firstSeat = $registration->decisions()[0] ?? [];
            $registeredSequence = $firstSeat['sequence'] ?? null;
            if (
                ($firstSeat['stream_version'] ?? null) !== 1 || !is_int($removedSequence)
                || !is_int($registeredSequence) || $registeredSequence <= $removedSequence
            ) {
                throw new RecordNotFoundException();
            }
            if ($laterRemoved) {
                $sequence = $secondClosure->event->payload()['seat']['sequence'] ?? null;
                if (!is_int($sequence) || $sequence <= $registeredSequence) {
                    throw new CorruptHistoryException();
                }
            }
            if (
                $replacement->section() !== $section->value
                || $registration->sectionVersion() !== $replacement->sectionVersion()
                || $firstRegistration->sectionVersion() !== $original->sectionVersion()
            ) {
                throw new CorruptHistoryException();
            }
            $same = static fn(?string $a, ?string $b): ?bool => $a === null || $b === null ? null : $a === $b;
            $result = $this->archiveSummary($source, $removedAt, $archive) + [
                'later_enrollment_id' => $later->value,
                'later_status' => $registration->notificationStatus() ?? throw new CorruptHistoryException(),
                'later_status_at' => str_replace(' ', 'T', $registration->facts()['status_at']) . 'Z',
                'later_original_milli' => $replacement->originalRegisteredCredits()['attempted_milli'] ?? null,
                ...$comparison,
                'same_registration_pursuit' => $same(
                    $firstRegistration->registrationPursuit()?->value,
                    $registration->registrationPursuit()?->value
                ),
                'same_course_publication' => $same(
                    $original->registrationCourseVersion(),
                    $replacement->registrationCourseVersion()
                ),
                'same_section_publication' => $same($original->sectionVersion(), $replacement->sectionVersion()),
            ];
            $this->audit->record($actor, 'registration.archived_credits_compared', $enrollment);
            if ($laterRemoved) {
                $this->audit->record($actor, 'registration.archived_credits_compared', $later);
            }
            $this->authorize($actor);
            $budget->checkTime();
            return $result;
        });
    }

    public function history(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        ?string $cursor = null,
    ): array {
        $actor = $this->authorize();
        return $this->transactions->run(function () use ($student, $section, $enrollment, $cursor, $actor): array {
            $this->lock($student, $section, $actor);
            $budget = $this->budget();
            $this->audit->record($actor, 'registration.archived_credits_history_read', $enrollment);
            $this->authorize($actor);
            $this->state($student, $section, $enrollment, $budget);
            $page = $budget->page($this->history, $this->stream($enrollment), $cursor, 20);
            $items = [];
            foreach ($page->events as $record) {
                if ($record->operation === null || $this->history->verifyOperation($record->operation) !== 1) {
                    throw new CorruptHistoryException();
                }
                $payload = $record->event->payload();
                $items[] = [
                    'version' => $record->event->playhead(),
                    'previous_registered_milli' => $payload['previous_registered_milli'],
                    'registered_milli' => $payload['registered_milli'],
                    'effective_at' => $record->context->effectiveAt?->format(DATE_ATOM),
                    'recorded_at' => $record->recordedAt->format(DATE_ATOM),
                ];
            }
            $this->authorize($actor);
            $budget->checkTime();
            return [
                'student_id' => $student->value,
                'section_id' => $section->value,
                'enrollment_id' => $enrollment->value,
                'cursor' => $cursor,
                'items' => $items,
                'next_cursor' => $page->nextCursor,
            ];
        });
    }

    public function review(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        int $version,
        int $milli,
        #[\SensitiveParameter] string $reason,
    ): array {
        $actor = $this->authorize();
        $reason = $this->reason($reason);
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $version,
            $milli,
            $reason,
            $actor,
        ): array {
            $this->lock($student, $section, $actor);
            [$source, $effectiveAt, $archive] = $this->state($student, $section, $enrollment, $this->budget());
            $before = $this->before($source, $archive, $version, $milli);
            $operation = EntityId::generate();
            $intent = $this->intent($source, $version, $milli, $reason);
            $this->authorize($actor);
            return [
                'operation_id' => $operation->value,
                'student_id' => $source['student_id'],
                'section_id' => $source['section_id'],
                'enrollment_id' => $source['enrollment_id'],
                'expected_version' => $version,
                'previous_registered_milli' => $before,
                'registered_milli' => $milli,
                'removed_at' => $effectiveAt->format(DATE_ATOM),
                'review_token' => $this->proofs->issue(self::REVIEW, 'staff', $enrollment, $actor, $operation, $intent),
            ];
        });
    }

    public function confirm(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        EntityId $operation,
        int $version,
        int $milli,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $proof,
    ): array {
        $actor = $this->authorize();
        $reason = $this->reason($reason);
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $operation,
            $version,
            $milli,
            $reason,
            $proof,
            $actor,
        ): array {
            $this->lock($student, $section, $actor);
            $budget = $this->budget();
            [$source, $effectiveAt, $archive, $accepted] = $this->state(
                $student,
                $section,
                $enrollment,
                $budget,
                $operation,
            );
            $intent = $this->intent($source, $version, $milli, $reason);
            $this->proofs->validate(
                $proof,
                self::REVIEW,
                'staff',
                $enrollment,
                $actor,
                $operation,
                $intent,
                $accepted !== null,
            );
            if ($accepted !== null) {
                return $this->accepted($source, $intent, $accepted, $actor, $operation);
            }

            $before = $this->before($source, $archive, $version, $milli);
            $stream = $this->stream($enrollment);
            $event = ArchivedRegisteredCreditsWereCorrected::occur(
                $stream->aggregateId,
                [
                    'decision_id' => $operation->value,
                    'previous_decision_id' => $archive->decision(),
                    'source' => $source,
                    'previous_registered_milli' => $before,
                    'registered_milli' => $milli,
                ],
                ['__aggregate_type' => RemovedAttemptArchive::STREAM],
            )->withPlayhead($version + 1);
            $archive->acceptHistorical($event);
            $this->history->append(
                $stream,
                $operation,
                $version,
                new EventContext(
                    $actor,
                    $effectiveAt,
                    $operation,
                    new EntityId($event->payload()['previous_decision_id'] ?? $source['academic_drop_decision_id']),
                    $reason,
                ),
                [$event],
            );
            $this->audit->record($actor, 'registration.archived_credits_corrected', $enrollment);
            [$finalSource, , $final, $saved] = $this->state($student, $section, $enrollment, $budget, $operation);
            if ($finalSource !== $source || $final->playhead() !== $version + 1 || $saved === null) {
                throw new CorruptHistoryException();
            }
            $this->proofs->validate($proof, self::REVIEW, 'staff', $enrollment, $actor, $operation, $intent);
            return $this->receiptFor($saved, $actor, $operation);
        });
    }

    /**
     * The receipt a confirmed correction returned, read under the confirm's own locks and checks;
     * it records nothing.
     *
     * @return array<string,mixed>
     */
    public function confirmed(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        EntityId $operation,
        int $version,
        int $milli,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $proof,
    ): array {
        $actor = $this->authorize();
        $reason = $this->reason($reason);
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $operation,
            $version,
            $milli,
            $reason,
            $proof,
            $actor,
        ): array {
            $this->lock($student, $section, $actor);
            [$source, , , $accepted] = $this->state($student, $section, $enrollment, $this->budget(), $operation);
            if ($accepted === null) {
                throw new RecordNotFoundException(
                    trans('This registered-credit correction was not recorded. Review it again.'),
                );
            }
            $intent = $this->intent($source, $version, $milli, $reason);
            $this->proofs->validate($proof, self::REVIEW, 'staff', $enrollment, $actor, $operation, $intent, true);
            return $this->accepted($source, $intent, $accepted, $actor, $operation);
        });
    }

    /**
     * An accepted correction may only be replayed under the review that recorded it.
     *
     * @param array<string,mixed> $source
     * @return array<string,mixed>
     */
    private function accepted(
        array $source,
        string $intent,
        StoredEvent $accepted,
        EntityId $actor,
        EntityId $operation,
    ): array {
        if (
            $this->intent(
                $source,
                $accepted->event->playhead() - 1,
                $accepted->event->payload()['registered_milli'],
                $accepted->context->reason ?? '',
            ) !== $intent
        ) {
            throw new ConcurrentModificationException(
                trans('This correction reference belongs to another review.'),
            );
        }
        return $this->receiptFor($accepted, $actor, $operation);
    }

    public function findReceipt(EntityId $student, EntityId $operation): array
    {
        $actor = $this->authorize();
        return $this->transactions->run(function () use ($student, $operation, $actor): array {
            $events = $this->evidence->operationEvents($operation);
            $this->authorize($actor);
            if (
                $events === null || count($events) !== 1 ||
                !$events[0]->event instanceof ArchivedRegisteredCreditsWereCorrected ||
                $events[0]->context->actor?->value !== $actor->value ||
                $events[0]->event->payload()['source']['student_id'] !== $student->value
            ) {
                throw new RecordNotFoundException();
            }
            // Use the operation only to locate the attempt. Reverify the original closure and full archive.
            $source = $events[0]->event->payload()['source'];
            $receipt = $this->receipt(
                $student,
                new EntityId($source['section_id']),
                new EntityId($source['enrollment_id']),
                $operation,
            );
            $this->authorize($actor);
            return $receipt;
        });
    }

    public function receipt(EntityId $student, EntityId $section, EntityId $enrollment, EntityId $operation): array
    {
        $actor = $this->authorize();
        return $this->transactions->run(function () use ($student, $section, $enrollment, $operation, $actor): array {
            $this->lock($student, $section, $actor);
            $budget = $this->budget();
            [$source, , , $accepted] = $this->state($student, $section, $enrollment, $budget, $operation);
            if ($accepted === null || $accepted->context->actor?->value !== $actor->value) {
                throw new RecordNotFoundException();
            }
            $this->audit->record($actor, 'registration.archived_credits_receipt_read', $enrollment);
            [$current, , , $verified] = $this->state($student, $section, $enrollment, $budget, $operation);
            if (
                $current !== $source || $verified === null
                || !$verified->event->eventId()->equals($accepted->event->eventId())
            ) {
                throw new CorruptHistoryException();
            }
            $budget->checkTime();
            return $this->receiptFor($verified, $actor, $operation);
        });
    }

    private function state(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        HistoryReadBudget $budget,
        ?EntityId $operation = null,
    ): array {
        [$credit, $root, $facts] = $this->credits->decisionRecord($student, $section, $enrollment, true, $budget);
        $registered = $root->registeredCredits();
        if (
            $facts['status'] !== 'D' ||
            $registered === null ||
            ($facts['basis'] ?? null) === 'audit' ||
            $root->registrationTermId() === null
        ) {
            throw new RecordNotFoundException();
        }
        $removed = $this->enrollments->removedAttempt(
            $enrollment,
            $student,
            $section,
            new EntityId($root->registrationTermId()),
            $budget,
        );
        $closure = $removed['closure'];
        $effectiveAt = $this->credits->verifyEarlyRemoval($credit, $root, $closure, $budget);
        $source = [
            'enrollment_id' => $enrollment->value,
            'student_id' => $student->value,
            'section_id' => $section->value,
            'credit_id' => $credit->value,
            'enrollment_closure_event_id' => $closure->id->value,
            'academic_drop_decision_id' => $root->decision(),
            'registered_milli_at_removal' => $registered['attempted_milli'],
        ];

        $stream = $this->stream($enrollment);
        $archive = RemovedAttemptArchive::root($stream->aggregateId);
        $accepted = null;
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            foreach ($page->events as $saved) {
                $payload = $saved->event->payload();
                if (
                    !$saved->event instanceof ArchivedRegisteredCreditsWereCorrected ||
                    $saved->operation?->value !== ($payload['decision_id'] ?? null) ||
                    $saved->context->correlation?->value !== $saved->operation?->value ||
                    $saved->context->actor === null ||
                    $saved->context->reason === null ||
                    $saved->context->effectiveAt != $effectiveAt ||
                    $saved->context->causation?->value !== ($archive->decision() ?? $root->decision())
                ) {
                    throw new CorruptHistoryException();
                }
                $archive->acceptHistorical($saved->event);
                if ($operation !== null && $saved->operation->value === $operation->value) {
                    $accepted = $saved;
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($archive->source() !== null && $archive->source() != $source) {
            throw new CorruptHistoryException();
        }
        return [$source, $effectiveAt, $archive, $accepted, $root, $closure, $removed['registration']];
    }

    private function receiptFor(StoredEvent $saved, EntityId $actor, EntityId $operation): array
    {
        if ($saved->context->actor?->value !== $actor->value) {
            throw new RecordNotFoundException();
        }
        if ($this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
        $this->authorize($actor);
        $payload = $saved->event->payload();
        return [
            'operation_id' => $operation->value,
            'student_id' => $payload['source']['student_id'],
            'section_id' => $payload['source']['section_id'],
            'enrollment_id' => $payload['source']['enrollment_id'],
            'version' => $saved->event->playhead(),
            'previous_registered_milli' => $payload['previous_registered_milli'],
            'registered_milli' => $payload['registered_milli'],
            'effective_at' => $saved->context->effectiveAt?->format(DATE_ATOM),
            'recorded_at' => $saved->recordedAt->format(DATE_ATOM),
        ];
    }

    private function before(array $source, RemovedAttemptArchive $archive, int $version, int $milli): int
    {
        if ($version !== $archive->playhead()) {
            throw new ConcurrentModificationException(
                trans('The archived record changed. Review the correction again.'),
            );
        }
        $before = $archive->registeredMilli() ?? $source['registered_milli_at_removal'];
        if ($milli < 0 || $milli > 999999 || $milli === $before) {
            throw new ValidationException([[
                'field' => 'registered_milli',
                'message' => trans('Enter a different registered quantity from zero to 999.999.'),
            ]]);
        }
        return $before;
    }

    private function intent(array $source, int $version, int $milli, #[\SensitiveParameter] string $reason): string
    {
        return hash('sha256', json_encode([$source, $version, $milli, $reason], JSON_THROW_ON_ERROR));
    }

    private function reason(#[\SensitiveParameter] string $reason): string
    {
        $reason = trim($reason);
        if (
            $reason === '' || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason) > 1000 ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason)
        ) {
            throw new ValidationException([[
                'field' => 'reason',
                'message' => trans('Explain the institutional evidence in at most 1,000 characters.'),
            ]]);
        }
        return $reason;
    }

    private function authorize(?EntityId $expected = null): EntityId
    {
        $actor = $expected ?? $this->access->requirePermission(RegisteredCreditCorrection::PERMISSION);
        foreach (
            [
            RegisteredCreditCorrection::PERMISSION,
            'sis:student:read',
            'sis:registration:manage',
            'sis:gradebook:closed',
            ] as $permission
        ) {
            if ($this->access->requirePermission($permission)->value !== $actor->value) {
                throw new AccessDeniedException();
            }
        }
        return $actor;
    }

    private function lock(EntityId $student, EntityId $section, EntityId $actor): void
    {
        $this->records->lockStudent($student);
        $this->records->lockSection($section);
        $this->authorize($actor);
    }

    private function stream(EntityId $enrollment): StreamReference
    {
        return new StreamReference(new RemovedAttemptArchiveId($enrollment->value), RemovedAttemptArchive::STREAM);
    }

    private function budget(): HistoryReadBudget
    {
        return new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
    }
}
