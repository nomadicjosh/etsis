<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Service;

use Domain\AcademicRecord\ArchivedCeuAward;
use Domain\AcademicRecord\Event\ArchivedCeuAwardWasCorrected;
use Domain\AcademicRecord\ValueObject\ArchivedCeuAwardId;
use Domain\AcademicRecord\ValueObject\EarnedCeus;
use Domain\Audit\Repository\AuditTrail;
use Domain\Registration\ValueObject\SectionDefinitionV1;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

final readonly class ArchivedCeuCorrectionService
{
    private const string REVIEW = 'archived-ceu-correction';

    public function __construct(
        private EarnedCeuService $ceus,
        private HistoricalEventStore $history,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private ReviewProof $proofs,
    ) {
    }

    public function view(EntityId $student, EntityId $section, EntityId $enrollment, EntityId $award): array
    {
        return $this->transactions->run(function () use ($student, $section, $enrollment, $award): array {
            [$basis, $archive] = $this->state($student, $section, $enrollment, $award, $this->budget());
            return $this->comparison($basis, $archive);
        });
    }

    public function review(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        EntityId $award,
        int $version,
        int $amount,
        string $completion,
        #[\SensitiveParameter] string $reason,
    ): array {
        $reason = $this->reason($reason);
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $award,
            $version,
            $amount,
            $completion,
            $reason,
        ): array {
            [$basis, $archive] = $this->state($student, $section, $enrollment, $award, $this->budget());
            $after = $this->proposed($basis, $amount, $completion);
            $comparison = $this->comparison($basis, $archive);
            $this->fresh($comparison, $version, $after);
            $operation = EntityId::generate();
            return $comparison + [
                'operation_id' => $operation->value,
                'after' => $after,
                'review_token' => $this->proofs->issue(
                    self::REVIEW,
                    'staff',
                    $award,
                    $basis['actor'],
                    $operation,
                    $this->intent($basis, $version, $after, $reason),
                ),
            ];
        });
    }

    public function confirm(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        EntityId $award,
        EntityId $operation,
        int $version,
        int $amount,
        string $completion,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $proof,
    ): array {
        $reason = $this->reason($reason);
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $award,
            $operation,
            $version,
            $amount,
            $completion,
            $reason,
            $proof,
        ): array {
            $budget = $this->budget();
            [$basis, $archive, $accepted] = $this->state($student, $section, $enrollment, $award, $budget, $operation);
            $actor = $basis['actor'];
            $after = $this->proposed($basis, $amount, $completion);
            $intent = $this->intent($basis, $version, $after, $reason);
            $this->proofs->validate(
                $proof,
                self::REVIEW,
                'staff',
                $award,
                $actor,
                $operation,
                $intent,
                $accepted !== null,
            );
            if ($accepted !== null) {
                return $this->replayed($basis, $accepted, $intent, $operation, $actor);
            }

            $comparison = $this->comparison($basis, $archive);
            $this->fresh($comparison, $version, $after);
            $stream = $this->stream($award);
            $previousDecision = $archive->decision();
            $event = ArchivedCeuAwardWasCorrected::occur($stream->aggregateId, [
                'decision_id' => $operation->value,
                'previous_decision_id' => $previousDecision,
                'source' => $basis['source'],
                'before' => $comparison['current'],
                'after' => $after,
            ], ['__aggregate_type' => ArchivedCeuAward::STREAM])->withPlayhead($version + 1);
            $archive->acceptHistorical($event);
            $this->history->append($stream, $operation, $version, new EventContext(
                $actor,
                $basis['effective_at'],
                $operation,
                new EntityId($previousDecision ?? $award->value),
                $reason,
            ), [$event]);
            $this->audit->record($actor, 'academic.archived_ceu_corrected', $enrollment);
            [$latest, $final, $saved] = $this->state($student, $section, $enrollment, $award, $budget, $operation);
            if ($latest['actor']->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            if (
                $latest['source'] !== $basis['source'] ||
                $final->playhead() !== $version + 1 ||
                $saved === null ||
                !$saved->event->eventId()->equals($event->eventId())
            ) {
                throw new CorruptHistoryException();
            }
            $this->proofs->validate($proof, self::REVIEW, 'staff', $award, $actor, $operation, $intent);
            return $this->accepted($saved, $operation, $actor);
        });
    }

    /**
     * The result of a correction this actor already confirmed, read under the confirm's own checks and locks.
     * Records nothing; a review that was never confirmed is not found.
     *
     * @return array<string,mixed>
     */
    public function confirmed(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        EntityId $award,
        EntityId $operation,
        int $version,
        int $amount,
        string $completion,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $proof,
    ): array {
        $reason = $this->reason($reason);
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $award,
            $operation,
            $version,
            $amount,
            $completion,
            $reason,
            $proof,
        ): array {
            [$basis, , $accepted] = $this->state($student, $section, $enrollment, $award, $this->budget(), $operation);
            $actor = $basis['actor'];
            if ($accepted === null) {
                throw new RecordNotFoundException(trans('This archived CEU correction was not confirmed.'));
            }
            $intent = $this->intent($basis, $version, $this->proposed($basis, $amount, $completion), $reason);
            $this->proofs->validate($proof, self::REVIEW, 'staff', $award, $actor, $operation, $intent, true);
            return $this->replayed($basis, $accepted, $intent, $operation, $actor);
        });
    }

    /** @return array<string,mixed> */
    private function replayed(
        array $basis,
        StoredEvent $accepted,
        string $intent,
        EntityId $operation,
        EntityId $actor,
    ): array {
        if (
            $intent !== $this->intent(
                $basis,
                $accepted->event->playhead() - 1,
                $accepted->event->payload()['after'],
                $accepted->context->reason ?? '',
            )
        ) {
            throw new ConcurrentModificationException(
                trans('This correction reference belongs to another review.'),
            );
        }
        return $this->accepted($accepted, $operation, $actor);
    }

    public function findReceipt(EntityId $student, EntityId $operation): array
    {
        return $this->transactions->run(function () use ($student, $operation): array {
            $route = $this->ceus->archivedCorrectionRoute($student, $operation);
            $receipt = $this->receipt($student, $route['section'], $route['enrollment'], $route['award'], $operation);
            $this->ceus->verifyArchiveActor($route['actor']);
            return $receipt;
        });
    }

    public function receipt(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        EntityId $award,
        EntityId $operation,
    ): array {
        return $this->transactions->run(function () use ($student, $section, $enrollment, $award, $operation): array {
            $budget = $this->budget();
            [$basis, , $accepted] = $this->state($student, $section, $enrollment, $award, $budget, $operation);
            if ($accepted === null || $accepted->context->actor?->value !== $basis['actor']->value) {
                throw new RecordNotFoundException();
            }
            $this->audit->record($basis['actor'], 'academic.archived_ceu_receipt_read', $enrollment);
            $current = $this->ceus->removedAwardEvidence($student, $section, $enrollment, $award, $budget);
            if ($current['source'] !== $basis['source']) {
                throw new CorruptHistoryException();
            }
            $this->ceus->verifyArchiveActor($basis['actor']);
            $budget->checkTime();
            return $this->accepted($accepted, $operation, $basis['actor']);
        });
    }

    public function history(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        EntityId $award,
        ?string $cursor = null,
    ): array {
        return $this->transactions->run(function () use ($student, $section, $enrollment, $award, $cursor): array {
            $budget = $this->budget();
            [$basis, $archive] = $this->state($student, $section, $enrollment, $award, $budget);
            $page = $budget->page($this->history, $this->stream($award), $cursor, 20);
            $version = $archive->playhead();
            if ($page->throughVersion > $version || ($cursor === null && $page->throughVersion !== $version)) {
                throw new CorruptHistoryException();
            }
            $items = [];
            foreach ($page->events as $record) {
                $items[] = [
                    'version' => $record->event->playhead(),
                    'before' => $record->event->payload()['before'],
                    'after' => $record->event->payload()['after'],
                    'effective_at' => $record->context->effectiveAt?->format(DATE_ATOM),
                    'recorded_at' => $record->recordedAt->format(DATE_ATOM),
                ];
            }
            $this->audit->record($basis['actor'], 'academic.archived_ceu_history_read', $enrollment);
            $current = $this->ceus->removedAwardEvidence($student, $section, $enrollment, $award, $budget);
            if ($current['source'] !== $basis['source']) {
                throw new CorruptHistoryException();
            }
            foreach ($page->events as $record) {
                if ($record->operation === null || $this->history->verifyOperation($record->operation) !== 1) {
                    throw new CorruptHistoryException();
                }
            }
            $this->ceus->verifyArchiveActor($basis['actor']);
            $budget->checkTime();
            return [
                'student_id' => $student->value,
                'section_id' => $section->value,
                'enrollment_id' => $enrollment->value,
                'award_decision_id' => $award->value,
                'cursor' => $cursor,
                'version' => $version,
                'through_version' => $page->throughVersion,
                'items' => $items,
                'next_cursor' => $page->nextCursor,
            ];
        });
    }

    private function state(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        EntityId $award,
        HistoryReadBudget $budget,
        ?EntityId $operation = null,
    ): array {
        $basis = $this->ceus->removedAwardEvidence($student, $section, $enrollment, $award, $budget);
        $stream = $this->stream($award);
        $archive = ArchivedCeuAward::root($stream->aggregateId);
        $accepted = null;
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            foreach ($page->events as $saved) {
                if (!$saved->event instanceof ArchivedCeuAwardWasCorrected || $saved->operation === null) {
                    throw new CorruptHistoryException();
                }
                ArchivedCeuAward::validateContext($saved->event->payload(), $saved->context, $saved->operation);
                $archive->acceptHistorical($saved->event);
                if ($saved->operation->value === $operation?->value) {
                    $accepted = $saved;
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($archive->source() !== null && $archive->source() != $basis['source']) {
            throw new CorruptHistoryException();
        }
        $this->ceus->verifyArchiveActor($basis['actor']);
        return [$basis, $archive, $accepted];
    }

    private function comparison(array $basis, ArchivedCeuAward $archive): array
    {
        return [
            'student_id' => $basis['source']['student_id'],
            'section_id' => $basis['source']['section_id'],
            'enrollment_id' => $basis['source']['enrollment_id'],
            'award_decision_id' => $basis['source']['award_decision_id'],
            'original' => $basis['source']['award'],
            'current' => $archive->award() ?? $basis['source']['award'],
            'effective_at' => $basis['source']['award_effective_at'],
            'expected_version' => $archive->playhead(),
        ];
    }

    private function proposed(array $basis, int $amount, string $completion): array
    {
        SectionDefinitionV1::assertDate($completion);
        $award = $basis['source']['award'];
        if ($amount < 0 || $amount > $award['offered_milli']) {
            throw new ValidationException([[
                'field' => 'earned_milli',
                'message' => trans('Use a quantity within the original offering.'),
            ]]);
        }
        if ($completion > $basis['effective_at']->format('Y-m-d')) {
            throw new ValidationException([[
                'field' => 'completed_on',
                'message' => trans('Use a completion date on or before the original award date.'),
            ]]);
        }
        return array_replace($award, ['earned_milli' => $amount, 'completed_on' => $completion]);
    }

    private function fresh(array $comparison, int $version, array $after): void
    {
        if ($comparison['expected_version'] !== $version) {
            throw new ConcurrentModificationException(
                trans('The archived record changed. Review the correction again.'),
            );
        }
        if (EarnedCeus::same($comparison['current'], $after)) {
            throw new ValidationException([[
                'field' => 'earned_milli',
                'message' => trans('Change the archived CEU quantity or completion date.'),
            ]]);
        }
    }

    private function accepted(StoredEvent $record, EntityId $operation, EntityId $actor): array
    {
        if ($record->context->actor?->value !== $actor->value) {
            throw new RecordNotFoundException();
        }
        if ($this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
        $this->ceus->verifyArchiveActor($actor);
        $payload = $record->event->payload();
        return [
            'operation_id' => $operation->value,
            'student_id' => $payload['source']['student_id'],
            'section_id' => $payload['source']['section_id'],
            'enrollment_id' => $payload['source']['enrollment_id'],
            'award_decision_id' => $payload['source']['award_decision_id'],
            'version' => $record->event->playhead(),
            'before' => $payload['before'],
            'after' => $payload['after'],
            'effective_at' => $record->context->effectiveAt?->format(DATE_ATOM),
            'recorded_at' => $record->recordedAt->format(DATE_ATOM),
        ];
    }

    private function intent(array $basis, int $version, array $after, #[\SensitiveParameter] string $reason): string
    {
        return hash('sha256', json_encode(
            [$basis['source'], $version, $after['earned_milli'], $after['completed_on'], $reason],
            JSON_THROW_ON_ERROR,
        ));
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

    private function stream(EntityId $award): StreamReference
    {
        return new StreamReference(new ArchivedCeuAwardId($award->value), ArchivedCeuAward::STREAM);
    }

    private function budget(): HistoryReadBudget
    {
        return new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
    }
}
