<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Event\PrimaryProgramWasObserved;
use Domain\Student\Event\PrimaryProgramWasSelected;
use Domain\Student\Repository\StudentPrimaryProgramRepository;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Student;
use Domain\Student\StudentPrimaryProgram;
use Domain\Student\StudentProgram;
use Domain\Student\ValueObject\PrimaryProgramSchema;
use Domain\Student\ValueObject\StudentPrimaryProgramId;
use Qubus\Exception\Data\TypeException;

/** Internal ledger; authorized entry-point services own the student lock and atomic unit of work. */
final readonly class StudentPrimaryProgramLedger
{
    public function __construct(
        private StudentPrimaryProgramRepository $records,
        private StudentRecordRepository $students,
        private StudentProgramStatusLedger $statuses,
        private HistoricalEventStore $history,
        private StudentAccess $access,
        private Clock $clock,
    ) {
    }

    /**
     * Called after the first genuine assignment is recorded, under the matriculation transaction.
     * @throws TypeException
     */
    public function initialize(
        Student $student,
        EntityId $application,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
    ): void {
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException("The initial primary-program actor changed.");
        }
        $root = $this->load($student)["root"];
        if ($root->playhead() !== 0) {
            throw new CorruptHistoryException();
        }
        $decision = PublishedGradeId::forVersion($operation, "matriculation.primary");
        $e = \Domain\Student\Event\PrimaryProgramWasEstablished::occur(
            new StudentPrimaryProgramId($student->id->value),
            [
                "decision_id" => $decision->value,
                "student_id" => $student->id->value,
                "person_id" => $student->personId->value,
                "institutional_entry_term_id" => $student->entryTermId->value,
                "selection" => $this->selection($this->statuses->primaryAssignment($student)),
                "application_id" => $application->value,
            ],
            ["__aggregate_type" => "student_primary_program"],
        )->withPlayhead(1);
        $root->acceptHistorical($e);
        $this->history->append(
            $this->stream($student->id),
            $decision,
            0,
            new EventContext($actor, $this->clock->now(), $operation, reason: $reason),
            [$e],
        );
        $this->records->track($root);
    }
    /**
     * @throws TypeException
     */
    public function verify(
        Student $student,
        ?\Domain\Shared\EventSourcing\HistoryReadBudget $budget = null,
    ): int {
        return $this->load($student, budget: $budget, allowClosed: true)["root"]->playhead();
    }

    /**
     * @return array<string,mixed>
     * @throws TypeException
     */
    public function current(Student $student): array
    {
        $root = $this->load($student, allowClosed: true)["root"];
        return $root->selection() ?? $this->selection($this->statuses->primaryAssignment($student, allowClosed: true));
    }

    /** Transcript context may use the exact last-selected pursuit after it closes.
     * Older observations require an unambiguous matching pursuit rather than a date-based guess.
     * @return array<string,mixed>
     */
    public function documentContext(
        Student $student,
        \Domain\Shared\EventSourcing\HistoryReadBudget $budget,
    ): array {
        $loaded = $this->load($student, budget: $budget, allowClosed: true);
        $root = $loaded["root"];
        $context = $loaded["assignment_context"] ?? throw new CorruptHistoryException();
        return $context + [
            "primary_version" => $root->playhead(),
            "primary_earlier_history_unknown" => $root->earlierHistoryUnknown(),
            "selection" => $root->selection(),
        ];
    }

    /** @return array<string,mixed> */
    public function selection(StudentProgram $p): array
    {
        $program = $this->students->program($p->programId);
        $term = $this->students->term($p->entryTermId);
        $s = [
            "assignment_id" => $p->id->value,
            "program_id" => $p->programId->value,
            "entry_term_id" => $p->entryTermId->value,
            "program_code" => $program["code"],
            "program_title" => $program["title"],
            "entry_term_code" => $term["code"],
        ];
        PrimaryProgramSchema::selection($s);
        return $s;
    }

    /**
     * @return array<string,mixed>|null
     * @throws TypeException
     */
    public function receipt(Student $student, EntityId $operation, EntityId $actor): ?array
    {
        return $this->load($student, $operation, $actor, allowClosed: true)["receipt"];
    }

    public function selectionReceipt(Student $student, EntityId $operation, EntityId $actor): ?array
    {
        return $this->load($student, $operation, $actor, allowClosed: true, standalone: true)['receipt'];
    }

    public function verifyReceiptOperation(EntityId $operation): void
    {
        if ($this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
    }

    /**
     * @param array<string,mixed> $selection
     * @return array<string,mixed>
     * @throws TypeException
     */
    public function select(
        Student $student,
        StudentProgram $target,
        array $selection,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
        ?EntityId $correlation = null,
    ): array {
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException("The primary selection actor changed.");
        }
        PrimaryProgramSchema::selection($selection);
        $this->statuses->verify($target);
        if (
            $target->studentId->value !== $student->id->value ||
            $target->status !== "active" ||
            $selection["assignment_id"] !== $target->id->value ||
            $selection["program_id"] !== $target->programId->value ||
            $selection["entry_term_id"] !== $target->entryTermId->value
        ) {
            throw new CorruptHistoryException();
        }
        $root = $this->load($student, allowClosed: true)["root"];
        $expected = $root->playhead();
        $at = $this->clock->now();
        if ($expected === 0) {
            $observed = PublishedGradeId::forVersion($operation, "primary.program.observation");
            $e = PrimaryProgramWasObserved::occur(
                new StudentPrimaryProgramId($student->id->value),
                [
                    "decision_id" => $observed->value,
                    "student_id" => $student->id->value,
                    "person_id" => $student->personId->value,
                    "institutional_entry_term_id" => $student->entryTermId->value,
                    "selection" => $this->selection($this->statuses->primaryAssignment($student)),
                ],
                ["__aggregate_type" => "student_primary_program"],
            )->withPlayhead(1);
            $root->acceptHistorical($e);
            $this->history->append(
                $this->stream($student->id),
                $observed,
                0,
                new EventContext(
                    $actor,
                    $at,
                    $correlation ?? $operation,
                    reason: "Current primary pursuit observed before a reviewed selection; " .
                        "earlier primary history is unknown.",
                ),
                [$e],
            );
        }
        $previous = new EntityId($root->decision() ?? throw new CorruptHistoryException());
        $e = PrimaryProgramWasSelected::occur(
            new StudentPrimaryProgramId($student->id->value),
            [
                "decision_id" => $operation->value,
                "previous_decision_id" => $previous->value,
                "selection" => $selection,
            ],
            ["__aggregate_type" => "student_primary_program"],
        )->withPlayhead($root->playhead() + 1);
        $version = $root->playhead();
        $root->acceptHistorical($e);
        $this->history->append(
            $this->stream($student->id),
            $operation,
            $version,
            new EventContext($actor, $at, $correlation ?? $operation, $previous, $reason),
            [$e],
        );
        $this->records->project($root, $student, $expected);
        return $this->result($root, $operation, $at->format(DATE_ATOM));
    }

    /**
     * @return array<string,mixed>
     * @throws TypeException
     */
    public function timeline(Student $student, ?string $cursor): array
    {
        $loaded = $this->load($student, allowClosed: true);
        $root = $loaded["root"];
        $page = $this->history->page($this->stream($student->id), $cursor, 10);
        $items = [];
        foreach ($page->events as $stored) {
            $items[] = [
                "kind" =>
                    $stored->event instanceof \Domain\Student\Event\PrimaryProgramWasEstablished
                        ? "initial"
                        : ($stored->event instanceof PrimaryProgramWasObserved
                            ? "observation"
                            : "selection"),
                "selection" => $stored->event->payload()["selection"],
                "effective_at" => $stored->context->effectiveAt?->format(DATE_ATOM),
                "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
            ];
        }
        return [
            "items" => $items,
            "next_cursor" => $page->nextCursor,
            "history_recorded" => $root->playhead() > 0,
            "version" => $root->playhead(),
            "earlier_history_unknown" => $root->earlierHistoryUnknown(),
            "current_selection" =>
                $root->selection() ?? $this->selection(
                    $this->students->assignment(new EntityId($loaded["assignment_context"]["assignment_id"])),
                ),
        ];
    }

    /**
     * @return array{root:StudentPrimaryProgram,receipt:?array<string,mixed>,assignment_context:?array<string,mixed>}
     * @throws TypeException
     */
    private function load(
        Student $student,
        ?EntityId $operation = null,
        ?EntityId $actor = null,
        ?\Domain\Shared\EventSourcing\HistoryReadBudget $budget = null,
        bool $allowClosed = false,
        bool $standalone = false,
    ): array {
        $budget ??= new \Domain\Shared\EventSourcing\HistoryReadBudget();
        $root = StudentPrimaryProgram::root(new StudentPrimaryProgramId($student->id->value));
        $cursor = null;
        $receipt = null;
        do {
            $page = $budget->page($this->history, $this->stream($student->id), $cursor);
            foreach ($page->events as $stored) {
                $root->acceptHistorical($stored->event);
                if (
                    $stored->event instanceof PrimaryProgramWasSelected &&
                    $root->decision() === $operation?->value
                ) {
                    if ($stored->context->actor?->value !== $actor?->value) {
                        throw new AccessDeniedException("This primary selection belongs to another actor.");
                    }
                    if ($standalone && $stored->context->correlation?->value !== $operation?->value) {
                        continue;
                    }
                    if (
                        $standalone && (
                            $receipt !== null || $stored->operation?->value !== $operation?->value
                            || $stored->context->origin !== 'command' || $stored->context->reason === null
                        )
                    ) {
                        throw new CorruptHistoryException();
                    }
                    if ($standalone) {
                        $this->verifyReceiptOperation($operation ?? throw new CorruptHistoryException());
                    }
                    $receipt = $this->result(
                        $root,
                        $operation ?? throw new CorruptHistoryException(),
                        $stored->context->effectiveAt?->format(DATE_ATOM) ??
                            throw new CorruptHistoryException(),
                    );
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $m = $this->records->marker($student->id);
        $assignmentContext = null;
        if ($allowClosed && $root->selection() !== null) {
            $p = $this->students->assignment(new EntityId($root->selection()["assignment_id"]));
            $assignmentContext = $this->statuses->documentContext($p, $budget);
            if (
                $p->studentId->value !== $student->id->value ||
                $p->programId->value !== $student->programId->value
            ) {
                throw new CorruptHistoryException();
            }
        } elseif ($allowClosed) {
            $candidate = $this->statuses->primaryContext($student, $budget, true);
            $p = $candidate["assignment"];
            $assignmentContext = $candidate["context"];
        } else {
            $p = $this->statuses->primaryAssignment($student, $budget);
        }
        if ($root->playhead() === 0) {
            if ($m !== null) {
                throw new CorruptHistoryException();
            }
        } else {
            $s = $root->selection() ?? throw new CorruptHistoryException();
            if (
                $root->person() !== $student->personId->value ||
                $root->entryTerm() !== $student->entryTermId->value ||
                $s["assignment_id"] !== $p->id->value ||
                $s["program_id"] !== $p->programId->value ||
                $s["entry_term_id"] !== $p->entryTermId->value ||
                $m !== [
                    "id" => $student->id->value,
                    "assignment_id" => $p->id->value,
                    "stream_version" => $root->playhead(),
                    "last_decision_id" => $root->decision(),
                ]
            ) {
                throw new CorruptHistoryException();
            }
        }
        return ["root" => $root, "receipt" => $receipt, "assignment_context" => $assignmentContext];
    }

    /** @return array<string,mixed> */
    private function result(StudentPrimaryProgram $root, EntityId $operation, string $effective): array
    {
        return [
            "operation_id" => $operation->value,
            "selection" => $root->selection(),
            "version" => $root->playhead(),
            "effective_at" => $effective,
        ];
    }

    /**
     * @throws TypeException
     */
    private function stream(EntityId $id): StreamReference
    {
        return new StreamReference(new StudentPrimaryProgramId($id->value), "student_primary_program");
    }
}
