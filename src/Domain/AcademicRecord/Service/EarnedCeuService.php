<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Service;

use DateTimeImmutable;
use Domain\AcademicRecord\AcademicCredit;
use Domain\AcademicRecord\Event\ArchivedCeuAwardWasCorrected;
use Domain\AcademicRecord\Event\EarnedCeusWereDecided;
use Domain\AcademicRecord\Repository\AcademicCreditRepository;
use Domain\AcademicRecord\ValueObject\AcademicCreditId;
use Domain\AcademicRecord\ValueObject\EarnedCeus;
use Domain\Audit\Repository\AuditTrail;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Registration\Service\RetainedSectionReader;
use Domain\Registration\ValueObject\SectionDefinitionV1;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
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

/** Explicit registrar decisions, independent of academic-credit and grade calculations. */
final readonly class EarnedCeuService
{
    public function __construct(
        private InstitutionalCreditLedger $credits,
        private EnrollmentLedger $enrollments,
        private AcademicCreditRepository $records,
        private HistoricalEventStore $history,
        private HistoricalEventEvidence $evidence,
        private RetainedSectionReader $sections,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proofs,
        private \Domain\Audit\Repository\ActorDirectory $actors,
    ) {
    }

    public function records(
        EntityId $student,
        ?EntityId $after = null,
        bool $removed = false,
        ?EntityId $enrollment = null,
    ): array {
        if ($after !== null && $enrollment !== null) {
            throw new ValidationException([['field' => 'enrollment_id', 'message' => trans(
                'Choose an enrollment reference or a records page, not both.',
            )]]);
        }
        $actor = $this->authorize($removed, $removed);
        return $this->transactions->run(function () use ($student, $after, $actor, $removed, $enrollment): array {
            $this->records->lockStudent($student);
            $this->sameActor($actor, $removed, $removed);
            if ($enrollment !== null) {
                $result = $this->exactRecord($student, $enrollment, $actor, $removed);
            } else {
                $result = $this->recordPage($student, $after, $removed);
            }
            $canReadRemoved = $removed;
            if (!$removed) {
                try {
                    $this->sameActor($actor, true, true);
                    $canReadRemoved = true;
                } catch (AccessDeniedException) {
                }
            }
            $this->sameActor($actor, $removed, $removed);
            return $result + ['student_id' => $student->value, 'after' => $after?->value,
                'removed' => $removed, 'can_read_removed' => $canReadRemoved]
                + ($enrollment === null ? [] : ['enrollment_id' => $enrollment->value]);
        });
    }

    private function exactRecord(EntityId $student, EntityId $enrollment, EntityId $actor, bool $removed): array
    {
        $empty = ['items' => [], 'next_after' => null];
        $mapping = $this->records->forEnrollment($enrollment);
        if (($mapping['student_id'] ?? null) !== $student->value) {
            return $empty;
        }
        $section = new EntityId($mapping['section_id']);
        $this->records->lockSection($section);
        $this->sameActor($actor, $removed, $removed);
        $current = $this->records->enrollment($enrollment);
        if (($current === null) !== $removed) {
            return $empty;
        }
        $budget = new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
        try {
            [$id, $root, $facts, $offered] = $removed
            ? $this->removedSource($student, $section, $enrollment, $budget)
            : $this->source($student, $section, $enrollment, $budget);
        } catch (RecordNotFoundException) {
            return $empty;
        }
        if (!$removed && $offered === null && $root->earnedCeus() === null) {
            return $empty;
        }
        $budget->checkTime();
        return ['items' => [[
            'id' => $id->value, 'section_id' => $section->value, 'enrollment_id' => $enrollment->value,
            'course_code' => $facts['course_code'], 'course_title' => $facts['course_title'],
        ]], 'next_after' => null];
    }

    private function recordPage(EntityId $student, ?EntityId $after, bool $removed): array
    {
        $budget = new HistoryReadBudget();
        if ($after !== null) {
            $boundary = $this->records->mapping($after) ?? throw new RecordNotFoundException();
            if (($boundary['student_id'] ?? null) !== $student->value) {
                throw new RecordNotFoundException();
            }
            $this->recordPageSource($student, $boundary, $budget, $removed);
        }
        $rows = $removed
        ? $this->records->removedCeuRecords($student, $after)
        : $this->records->ceuRecords($student, $after);
        $items = [];
        foreach ($rows as $index => $row) {
            [, $root, $facts, $offered] = $this->recordPageSource($student, $row, $budget, $removed);
            if ($index < 20 && ($removed || $offered !== null || $root->earnedCeus() !== null)) {
                $items[] = $row + ['course_code' => $facts['course_code'], 'course_title' => $facts['course_title']];
            }
        }
        $budget->checkTime();
        return ['items' => $items, 'next_after' => count($rows) > 20 ? $rows[19]['id'] : null];
    }

    private function recordPageSource(EntityId $student, array $row, HistoryReadBudget $budget, bool $removed): array
    {
        $section = new EntityId($row['section_id']);
        $enrollment = new EntityId($row['enrollment_id']);
        $source = $removed
        ? $this->removedSource($student, $section, $enrollment, $budget)
        : $this->source($student, $section, $enrollment, $budget);
        if ($source[0]->value !== $row['id']) {
            throw new CorruptHistoryException();
        }
        return $source;
    }

    public function view(EntityId $student, EntityId $section, EntityId $enrollment, bool $removed = false): array
    {
        $actor = $this->authorize($removed, $removed);
        return $this->transactions->run(function () use ($student, $section, $enrollment, $actor, $removed): array {
            $this->lock($student, $section, $actor, $removed);
            if ($removed) {
                $this->sameActor($actor, true, true);
                [, $root, $facts, $offered, $removedAt] = $this->removedSource(
                    $student,
                    $section,
                    $enrollment,
                    new HistoryReadBudget()
                );
                $this->sameActor($actor, true, true);
                return $this->summary($root, $facts, $offered)
                    + $this->attemptScope($student, $section, $enrollment)
                    + ['can_record' => false, 'can_manage' => false, 'removed' => true, 'removed_at' => $removedAt];
            }
            [, $root, $facts, $offered] = $this->source($student, $section, $enrollment, new HistoryReadBudget());
            $canRecord = false;
            $canManage = false;
            try {
                $this->sameActor($actor, true, $facts['status'] === 'W');
                $canManage = true;
                $canRecord = $this->eligible($root, $offered);
            } catch (AccessDeniedException) {
            }
            $this->sameActor($actor, false);
            return $this->summary($root, $facts, $offered) + $this->attemptScope($student, $section, $enrollment)
                + ['can_record' => $canRecord, 'can_manage' => $canManage, 'removed' => false,
                    'today' => $this->clock->now()->format('Y-m-d')];
        });
    }

    public function review(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        int $version,
        int $position,
        ?int $earnedMilli,
        string $effectiveOn,
        #[\SensitiveParameter] string $reason,
        bool $acknowledged,
        ?string $completedOn,
    ): array {
        $actor = $this->authorize(true);
        $reason = $this->reason($reason, $acknowledged);
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $version,
            $position,
            $earnedMilli,
            $effectiveOn,
            $reason,
            $acknowledged,
            $completedOn,
            $actor,
        ): array {
            $this->lock($student, $section, $actor, true);
            [, $root, $facts, $offered] = $this->source($student, $section, $enrollment, new HistoryReadBudget());
            $this->sameActor($actor, true, $facts['status'] === 'W');
            $award = $this->fresh(
                $root,
                $facts,
                $offered,
                $version,
                $position,
                $earnedMilli,
                $effectiveOn,
                $completedOn,
            );
            $operation = EntityId::generate();
            $command = ['operation_id' => $operation->value, 'expected_version' => $version,
                'expected_position' => $position, 'previous_award' => $root->earnedCeus(), 'award' => $award,
                'effective_on' => $effectiveOn, 'reason' => $reason, 'acknowledged' => $acknowledged];
            $intent = $this->intent($student, $section, $enrollment, $command);
            $this->sameActor($actor, true, $facts['status'] === 'W');
            return $this->summary($root, $facts, $offered) + $this->attemptScope($student, $section, $enrollment)
                + ['command' => $command,
                'review_token' => $this->proofs->issue(
                    'earned-ceus',
                    'staff',
                    $enrollment,
                    $actor,
                    $operation,
                    $intent,
                )];
        });
    }

    public function confirm(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        #[\SensitiveParameter] array $command,
        #[\SensitiveParameter] string $token,
    ): array {
        $actor = $this->authorize(true);
        [$operation, $award, $intent] = $this->confirmation($student, $section, $enrollment, $command);
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $command,
            $token,
            $actor,
            $operation,
            $award,
            $intent,
        ): array {
            $this->lock($student, $section, $actor, true);
            $budget = new HistoryReadBudget();
            [$id, $root, $facts, $offered] = $this->source($student, $section, $enrollment, $budget, true);
            $withdrawn = $facts['status'] === 'W';
            $closed = in_array($facts['status'], ['W', 'D'], true);
            $this->sameActor($actor, true, $closed);
            $accepted = $root->ceuDecision($operation);
            $this->proofs->validate(
                $token,
                'earned-ceus',
                'staff',
                $enrollment,
                $actor,
                $operation,
                $intent,
                $accepted !== null
            );
            if ($accepted !== null) {
                return $this->replayed($accepted, $intent, $operation, $actor, $closed);
            }
            $current = $this->fresh(
                $root,
                $facts,
                $offered,
                $command['expected_version'],
                $command['expected_position'],
                $award['earned_milli'],
                $command['effective_on'],
                $award['completed_on'],
            );
            if (
                !EarnedCeus::same($current, $award) ||
                !EarnedCeus::same($root->earnedCeus(), $command['previous_award'])
            ) {
                throw new ConcurrentModificationException(trans('The earned CEU basis changed. Review again.'));
            }
            $event = EarnedCeusWereDecided::occur(new AcademicCreditId($id->value), [
                'decision_id' => $operation->value, 'previous_decision_id' => $root->decision(),
                'previous_award' => $root->earnedCeus(), 'award' => $award, 'intent' => $intent,
            ], ['__aggregate_type' => 'academic_credit', 'independent_ceu_completion' => true] +
                ($withdrawn ? ['withdrawn_ceu_decision' => true] : []))->withPlayhead($root->playhead() + 1);
            $root->acceptHistorical($event);
            $receipt = $this->history->append(
                $this->stream($id),
                $operation,
                $command['expected_position'],
                new EventContext(
                    $actor,
                    new DateTimeImmutable($command['effective_on'], $this->clock->now()->getTimezone()),
                    $operation,
                    new EntityId($event->payload()['previous_decision_id']),
                    $command['reason']
                ),
                [$event]
            );
            $this->records->project(
                $root->credit() ?? throw new CorruptHistoryException(),
                $section,
                $facts['version'],
            );
            $this->records->recordEarnedCeus($id, $award);
            $this->audit->record($actor, 'academic.earned_ceus_decided', $id);
            [, $after, $projected, $finalOffered] = $this->source($student, $section, $enrollment, $budget);
            if (
                !EarnedCeus::same($after->earnedCeus(), $award) ||
                $after->playhead() !== $command['expected_position'] + 1 ||
                $projected !== array_replace($facts, ['version' => $facts['version'] + 1]) || $finalOffered !== $offered
            ) {
                throw new CorruptHistoryException();
            }
            $this->proofs->validate($token, 'earned-ceus', 'staff', $enrollment, $actor, $operation, $intent);
            $this->sameActor($actor, true, $closed);
            if ($this->history->verifyOperation($operation) !== 1) {
                throw new CorruptHistoryException();
            }
            return $receipt;
        });
    }

    /**
     * The receipt of a decision this actor already confirmed, read under the confirm's own checks and locks.
     * Records nothing; a review that was never confirmed is not found.
     *
     * @param array<string,mixed> $command
     * @return array<string,mixed>
     */
    public function confirmed(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        #[\SensitiveParameter] array $command,
        #[\SensitiveParameter] string $token,
    ): array {
        $actor = $this->authorize(true);
        [$operation, , $intent] = $this->confirmation($student, $section, $enrollment, $command);
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $token,
            $actor,
            $operation,
            $intent,
        ): array {
            $this->lock($student, $section, $actor, true);
            [, $root, $facts] = $this->source($student, $section, $enrollment, new HistoryReadBudget(), true);
            $closed = in_array($facts['status'], ['W', 'D'], true);
            $this->sameActor($actor, true, $closed);
            $accepted = $root->ceuDecision($operation) ?? throw new RecordNotFoundException(
                trans('This earned CEU decision was not confirmed.'),
            );
            $this->proofs->validate($token, 'earned-ceus', 'staff', $enrollment, $actor, $operation, $intent, true);
            return $this->replayed($accepted, $intent, $operation, $actor, $closed);
        });
    }

    /**
     * @param array<string,mixed> $command
     * @return array{EntityId,array<string,mixed>,string}
     */
    private function confirmation(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        #[\SensitiveParameter] array $command,
    ): array {
        $keys = ['operation_id', 'expected_version', 'expected_position', 'previous_award', 'award',
            'effective_on', 'reason', 'acknowledged'];
        if (
            count($command) !== count($keys) || array_diff(array_keys($command), $keys) !== [] ||
            !is_string($command['operation_id'] ?? null) || !is_int($command['expected_version'] ?? null) ||
            !is_int($command['expected_position'] ?? null) || !is_array($command['award'] ?? null) ||
            !is_string($command['effective_on'] ?? null) || !is_string($command['reason'] ?? null) ||
            ($command['acknowledged'] ?? null) !== true
        ) {
            throw new ValidationException([['field' => 'command', 'message' => trans(
                'Review the earned CEUs again.',
            )]]);
        }
        $operation = new EntityId($command['operation_id']);
        $award = new EarnedCeus($command['award'])->facts;
        $this->reason($command['reason'], true);
        return [$operation, $award, $this->intent($student, $section, $enrollment, $command)];
    }

    /**
     * @param array<string,mixed> $accepted
     * @return array<string,mixed>
     */
    private function replayed(
        array $accepted,
        string $intent,
        EntityId $operation,
        EntityId $actor,
        bool $closed,
    ): array {
        if (!hash_equals($accepted['intent'], $intent) || $this->history->verifyOperation($operation) !== 1) {
            throw new ConcurrentModificationException(trans('This operation belongs to another CEU decision.'));
        }
        $this->sameActor($actor, true, $closed);
        return $accepted['receipt'];
    }

    /** @return array<string,mixed> */
    public function receipt(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        EntityId $operation,
        bool $compare = false,
    ): array {
        $actor = $this->authorize(true);
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $operation,
            $compare,
            $actor,
        ): array {
            $this->lock($student, $section, $actor, true);
            $budget = new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
            [$credit, $root, $facts] = $this->source($student, $section, $enrollment, $budget, true);
            $closed = in_array($facts['status'], ['W', 'D'], true);
            $this->sameActor($actor, true, $closed);
            $receipt = $root->ceuDecision($operation)['receipt'] ?? throw new RecordNotFoundException();
            $stored = $this->evidence->recordedEvent(new EntityId($receipt['event_ids'][0]));
            if (
                !$stored->event instanceof EarnedCeusWereDecided ||
                $stored->context->correlation?->value !== $operation->value
            ) {
                throw new CorruptHistoryException();
            }
            if ($stored->context->actor?->value !== $actor->value) {
                throw new RecordNotFoundException();
            }
            $this->audit->record($actor, 'academic.earned_ceu_receipt_read', $enrollment);
            [$currentCredit, $current, $currentFacts] = $this->source($student, $section, $enrollment, $budget, true);
            if ($currentCredit->value !== $credit->value || $this->history->verifyOperation($operation) !== 1) {
                throw new CorruptHistoryException();
            }
            $this->sameActor(
                $actor,
                true,
                $closed || in_array($currentFacts['status'], ['W', 'D'], true)
                    || $stored->event->metaParam('withdrawn_ceu_decision', false)
            );
            $budget->checkTime();
            return $receipt + ($compare ? $this->attemptScope($student, $section, $enrollment) + [
                'original_award' => $stored->event->payload()['award'],
                'current_award' => $current->earnedCeus(),
                'current_position' => $current->playhead(),
                'removed' => $currentFacts['status'] === 'D',
            ] : []);
        });
    }

    public function history(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        ?string $cursor = null,
        bool $removed = false,
        ?EntityId $decision = null,
    ): array {
        $actor = $this->authorize(true, $removed);
        if ($decision !== null && (!$removed || $cursor !== null)) {
            throw new ValidationException([[
                'field' => 'decision_id',
                'message' => trans('Find one archived CEU decision by reference or read a history page.'),
            ]]);
        }
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $cursor,
            $actor,
            $removed,
            $decision,
        ): array {
            $this->lock($student, $section, $actor, true);
            $budget = new HistoryReadBudget();
            if ($removed) {
                $this->sameActor($actor, true, true);
                [$id, $root, $facts] = $this->removedSource($student, $section, $enrollment, $budget);
            } else {
                [$id, $root, $facts] = $this->source($student, $section, $enrollment, $budget);
            }
            $closed = in_array($facts['status'], ['W', 'D'], true);
            $this->sameActor($actor, true, $closed);
            $page = $decision === null
                ? $budget->page($this->history, $this->stream($id), $cursor, 10)
                : null;
            $events = $page?->events ?? $this->archivedDecision($id, $root, $decision);
            $items = [];
            foreach ($events as $stored) {
                if (!$stored->event instanceof EarnedCeusWereDecided) {
                    continue;
                }
                $payload = $stored->event->payload();
                $items[] = ['before' => $payload['previous_award'], 'after' => $payload['award'],
                    'effective_at' => $stored->context->effectiveAt?->format(DATE_ATOM),
                    'recorded_at' => $stored->recordedAt->format(DATE_ATOM), 'reason' => $stored->context->reason,
                    'actor_id' => $stored->context->actor?->value, 'position' => $stored->event->playhead()];
            }
            $names = $this->actors->names(array_values(array_map(
                static fn (string $id): EntityId => new EntityId($id),
                array_unique(array_filter(array_column($items, 'actor_id'))),
            )));
            foreach ($items as &$item) {
                $item['actor_name'] = $names[$item['actor_id']] ?? null;
            }
            unset($item);
            $this->sameActor($actor, true, $closed);
            $budget->checkTime();
            return ['items' => $items, 'next_cursor' => $page?->nextCursor, 'cursor' => $cursor, 'removed' => $removed]
                + $this->attemptScope($student, $section, $enrollment)
                + ($decision === null ? [] : ['decision_id' => $decision->value]);
        });
    }

    /** @return list<\Domain\Shared\EventSourcing\StoredEvent> */
    private function archivedDecision(EntityId $credit, AcademicCredit $root, EntityId $operation): array
    {
        $decision = $root->ceuDecision($operation);
        if ($decision === null) {
            return [];
        }
        $receipt = $decision['receipt'];
        $stored = $this->evidence->recordedEvent(new EntityId($receipt['event_ids'][0]));
        if (
            !$stored->event instanceof EarnedCeusWereDecided ||
            (string) $stored->event->aggregateId() !== $credit->value ||
            $stored->event->playhead() !== $receipt['first_version'] ||
            $stored->context->correlation?->value !== $operation->value ||
            $stored->operation?->value !== $operation->value ||
            $this->history->verifyOperation($operation) !== 1
        ) {
            throw new CorruptHistoryException();
        }
        return [$stored];
    }

    /** Internal evidence read for archive corrections. The writer must hold the enclosing transaction. */
    public function removedAwardEvidence(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        EntityId $award,
        HistoryReadBudget $budget,
    ): array {
        $actor = $this->authorize(true, true);
        $this->lock($student, $section, $actor, true);
        $this->sameActor($actor, true, true);
        [$credit, $root, , , , $closure] = $this->removedSource($student, $section, $enrollment, $budget);
        $original = $this->archivedDecision($credit, $root, $award)[0] ?? throw new RecordNotFoundException();
        $facts = $original->event->payload()['award'];
        if ($facts['earned_milli'] === null) {
            throw new RecordNotFoundException();
        }
        $revocation = new EntityId($root->latestCeuDecision() ?? throw new CorruptHistoryException());
        $revoked = $this->archivedDecision($credit, $root, $revocation)[0] ?? throw new CorruptHistoryException();
        if (
            $original->event->playhead() >= $revoked->event->playhead() ||
            !EarnedCeus::same($revoked->event->payload()['award'], $root->earnedCeus()) ||
            $original->context->effectiveAt === null
        ) {
            throw new CorruptHistoryException();
        }
        $this->sameActor($actor, true, true);
        $budget->checkTime();
        return [
            'actor' => $actor,
            'effective_at' => $original->context->effectiveAt,
            'source' => [
                'award_decision_id' => $award->value,
                'student_id' => $student->value,
                'section_id' => $section->value,
                'enrollment_id' => $enrollment->value,
                'credit_id' => $credit->value,
                'revocation_decision_id' => $revocation->value,
                'enrollment_closure_event_id' => $closure->id->value,
                'academic_drop_decision_id' => $root->decision(),
                'award_effective_at' => $original->context->effectiveAt->format(DATE_ATOM),
                'award' => $facts,
            ],
        ];
    }

    /** Internal routing only. The caller must verify the removed source and replay the award before disclosure. */
    public function archivedCorrectionRoute(EntityId $student, EntityId $operation): array
    {
        $actor = $this->authorize(true, true);
        $events = $this->evidence->operationEvents($operation);
        $this->verifyArchiveActor($actor);
        if (
            $events === null || count($events) !== 1 ||
            !$events[0]->event instanceof ArchivedCeuAwardWasCorrected ||
            $events[0]->context->actor?->value !== $actor->value ||
            $events[0]->event->payload()['source']['student_id'] !== $student->value
        ) {
            throw new RecordNotFoundException();
        }
        $record = $events[0];
        $payload = $record->event->payload();
        \Domain\AcademicRecord\ArchivedCeuAward::validateContext($payload, $record->context, $operation);
        return [
            'actor' => $actor,
            'section' => new EntityId($payload['source']['section_id']),
            'enrollment' => new EntityId($payload['source']['enrollment_id']),
            'award' => new EntityId($payload['source']['award_decision_id']),
        ];
    }

    public function verifyArchiveActor(EntityId $actor): void
    {
        $this->sameActor($actor, true, true);
    }

    private function attemptScope(EntityId $student, EntityId $section, EntityId $enrollment): array
    {
        return ['student_id' => $student->value, 'section_id' => $section->value,
            'enrollment_id' => $enrollment->value];
    }

    private function removedSource(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        HistoryReadBudget $budget
    ): array {
        $source = $this->source($student, $section, $enrollment, $budget, true);
        [$id, $root, $facts, $offered] = $source;
        $award = $root->earnedCeus();
        if ($facts['status'] !== 'D' || $award === null) {
            throw new RecordNotFoundException();
        }
        if ($award['earned_milli'] !== null || $award['offered_milli'] !== $offered) {
            throw new CorruptHistoryException();
        }
        $close = $this->enrollments->earlyRemoval(
            $enrollment,
            $student,
            $section,
            new EntityId($root->registrationTermId() ?? $facts['term_id']),
            $budget,
        );
        $effective = $this->credits->verifyEarlyRemoval($id, $root, $close, $budget);
        return [...$source, $effective->format(DATE_ATOM), $close];
    }

    private function source(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        HistoryReadBudget $budget,
        bool $allowRemoved = false
    ): array {
        [$id, $root, $facts] = $this->credits->decisionRecord($student, $section, $enrollment, $allowRemoved, $budget);
        $registered = $this->records->enrollment($enrollment);
        $removed = $registered === null && $allowRemoved && $facts['status'] === 'D';
        $sameScope = $registered !== null && $registered['student_id'] === $student->value &&
        $registered['section_id'] === $section->value && $registered['status'] === $facts['status'] &&
        $registered['term_id'] === ($root->registrationTermId() ?? $facts['term_id']);
        if (!$removed && !$sameScope) {
            throw new CorruptHistoryException();
        }
        $offered = null;
        $version = $root->sectionVersion();
        if ($version !== null) {
            $definition = $this->sections->definitions(
                [['section_id' => $section->value, 'version_id' => $version]],
                $budget
            )[$section->value][$version];
            $offered = $definition['continuing_education']['ceu_milli'] ?? null;
        }
        return [$id, $root, $facts, $offered];
    }

    private function fresh(
        AcademicCredit $root,
        array $facts,
        ?int $offered,
        int $version,
        int $position,
        ?int $milli,
        string $effectiveOn,
        ?string $completedOn,
    ): array {
        if ($facts['version'] !== $version || $root->playhead() !== $position) {
            throw new ConcurrentModificationException(trans('The academic record changed. Reload earned CEUs.'));
        }
        if (!$this->eligible($root, $offered)) {
            throw new ValidationException([['field' => 'earned_milli', 'message' =>
                trans(
                    'Earned CEUs need a verified active or withdrawn institutional attempt, '
                    . 'a published offering declaration, completion evidence and no pending grade correction.',
                )]]);
        }
        $completion = $completedOn;
        if ($completion === null) {
            throw new ValidationException([['field' => 'completed_on', 'message' =>
                trans('Enter the independently verified CEU completion date.')]]);
        }
        $award = new EarnedCeus(['earned_milli' => $milli, 'offered_milli' => $offered,
            'section_version_id' => $root->sectionVersion(), 'completed_on' => $completion])->facts;
        SectionDefinitionV1::assertDate($effectiveOn);
        if ($effectiveOn < $award['completed_on'] || $effectiveOn > $this->clock->now()->format('Y-m-d')) {
            throw new ValidationException([['field' => 'effective_on', 'message' =>
                trans('Use an effective date from actual completion through today.')]]);
        }
        if (($root->earnedCeus() === null && $milli === null) || EarnedCeus::same($root->earnedCeus(), $award)) {
            throw new ValidationException([['field' => 'earned_milli', 'message' => trans(
                'Change the recorded earned CEUs.',
            )]]);
        }
        return $award;
    }

    private function eligible(AcademicCredit $root, ?int $offered): bool
    {
        return $offered !== null && $root->canDecideEarnedCeus();
    }

    private function summary(AcademicCredit $root, array $facts, ?int $offered): array
    {
        return ['course_code' => $facts['course_code'], 'course_title' => $facts['course_title'],
            'withdrawn' => $facts['status'] === 'W',
            'offered_milli' => $offered, 'earned_ceus' => $root->earnedCeus(), 'completed_on' => $root->completedOn(),
            'expected_version' => $facts['version'], 'expected_position' => $root->playhead()];
    }

    private function intent(EntityId $student, EntityId $section, EntityId $enrollment, array $command): string
    {
        $normalize = function (mixed $value) use (&$normalize): mixed {
            if (!is_array($value)) {
                return $value;
            }
            ksort($value);
            return array_map($normalize, $value);
        };
        return hash('sha256', json_encode($normalize([$student->value, $section->value,
            $enrollment->value, $command]), JSON_THROW_ON_ERROR));
    }

    private function reason(string $reason, bool $acknowledged): string
    {
        if (
            !$acknowledged || trim($reason) === '' || mb_strlen($reason) > 1000 ||
            !mb_check_encoding($reason, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $reason)
        ) {
            throw new ValidationException([['field' => 'reason', 'message' =>
                trans(
                    'Confirm the institutional CEU evidence and explain the decision in at '
                    . 'most 1,000 characters.',
                )]]);
        }
        return trim($reason);
    }

    private function lock(EntityId $student, EntityId $section, EntityId $actor, bool $write): void
    {
        $this->records->lockStudent($student);
        $this->records->lockSection($section);
        $this->sameActor($actor, $write);
    }

    private function authorize(bool $write, bool $closed = false): EntityId
    {
        $actor = $this->access->requirePermission('sis:student:read');
        if ($write && $this->access->requirePermission(EarnedCeus::PERMISSION)->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        if ($closed && $this->access->requirePermission('sis:gradebook:closed')->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function sameActor(EntityId $actor, bool $write, bool $closed = false): void
    {
        if ($this->authorize($write, $closed)->value !== $actor->value) {
            throw new AccessDeniedException();
        }
    }

    private function stream(EntityId $credit): StreamReference
    {
        return new StreamReference(new AcademicCreditId($credit->value), 'academic_credit');
    }
}
