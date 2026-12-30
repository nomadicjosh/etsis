<?php

declare(strict_types=1);

namespace Domain\Transfer\Service;

use DateTimeImmutable;
use DomainException;
use Domain\AcademicRecord\ValueObject\GradeSnapshot;
use Domain\Catalog\Service\PublishedCourseReader;
use Domain\Gradebook\Service\AcademicGradeCatalog;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Event\TransferCreditWasEstablished;
use Domain\Transfer\Event\TransferCreditWasChanged;
use Domain\Transfer\Repository\TransferCreditRepository;
use Domain\Transfer\TransferCredit;
use Domain\Transfer\TransferEquivalency;
use Domain\Transfer\ValueObject\AwardChange;
use Domain\Transfer\ValueObject\TransferCreditId;
use Domain\Transfer\ValueObject\ImportedTransferSource;
use Domain\Transfer\ValueObject\InternalTransferSource;
use Domain\Transfer\ValueObject\TransferCreditFacts;
use Domain\Transfer\ValueObject\TransferAwardAcceptance;
use Domain\Transfer\ValueObject\TransferAwardRequest;
use Qubus\Exception\Data\TypeException;

use function Codefy\Framework\Helpers\trans;

/** Internal academic ledger. Entry-point services authorize and own student/catalog locks. */
final readonly class TransferCreditLedger
{
    public function __construct(
        private TransferCreditRepository $records,
        private HistoricalEventStore $history,
        private AcademicGradeCatalog $grades,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private Clock $clock,
        private PublishedCourseReader $courses,
        private \Domain\AcademicRecord\Service\WorkPursuitLedger $pursuits,
        private \Domain\Student\Repository\StudentRecordRepository $students,
        private \Domain\Student\Service\StudentPrimaryProgramLedger $primary,
        private \Domain\Admissions\Repository\AdmissionsRepository $admissions,
        private \Domain\Student\Service\StudentProgramStatusLedger $statuses,
    ) {
    }
    /** @param array<string,mixed> $reviewed */
    public function award(
        TransferAwardRequest $request,
        TransferEquivalency $rule,
        #[\SensitiveParameter] array $reviewed,
        EntityId $actor,
        HistoryReadBudget $budget,
    ): TransferAwardAcceptance {
        return $this->transactions->run(function () use (
            $request,
            $rule,
            $reviewed,
            $actor,
            $budget,
        ): TransferAwardAcceptance {
            $student = $request->student;
            $term = $request->term;
            $completed = $request->completedOn;
            $rank = $request->gradeRank;
            $courseVersion = $request->courseVersion;
            $assignment = $request->assignment;
            $this->actor($actor);
            if ($this->records->existing($student, $rule->id, $completed->format('Y-m-d')) !== null) {
                throw new \Domain\Shared\Exception\ConcurrentModificationException(trans(
                    'An existing transfer award reserves this completion. '
                    . 'Review that award or retry its original confirmation.'
                ));
            }
            if ($this->records->corrected($student, $rule->id, $completed->format("Y-m-d")) !== null) {
                throw new DomainException(
                    "An existing transfer award uses this corrected completion date. Review that award.",
                );
            }
            // Resolve only genuine new awards; an accepted retry preserves its original pursuit.
            $this->completionDate($completed->format('Y-m-d'));
            $selection = $this->primary->documentContext($this->admissions->student($student), $budget);
            $assignment ??= new EntityId($selection["assignment_id"]);
            $pursuit = $this->students->assignment($assignment);
            $pursuitVersion = $this->statuses->verify($pursuit, $budget);
            if ($pursuit->studentId->value !== $student->value || $pursuit->status !== "active") {
                throw new \Domain\Shared\Exception\ValidationException([
                    [
                        "field" => "assignment_id",
                        "message" => "Choose an active program pursuit belonging to this student.",
                    ],
                ]);
            }
            $id = $request->awardId();
            $creditId = $request->creditId();
            $publication = $this->courses->version(
                $rule->institutionalCourseId,
                $courseVersion,
                $budget,
            );
            $definition = $publication->definition;
            $termRow = $this->records->term($term, lock: true);
            $grade = GradeSnapshot::fromRow($this->grades->byCode(
                $rule->awardedGrade,
                $student,
                assignment: $assignment,
                budget: $budget,
            ))->facts;
            if (!$grade["passes"]) {
                throw new DomainException(
                    "The applicable grading policy does not award credit for this grade.",
                );
            }
            $source = [
                "award_id" => $id->value,
                "student_id" => $student->value,
                "equivalency_id" => $rule->id->value,
                "course_id" => $rule->institutionalCourseId->value,
                "term_id" => $term->value,
                "completed_on" => $completed->format("Y-m-d"),
                "institution_id" => $reviewed["institution_id"],
                "institution_code" => $reviewed["institution_code"],
                "institution_name" => $reviewed["institution_name"],
                "external_course_id" => $reviewed["external_course_id"],
                "external_code" => $reviewed["external_code"],
                "external_title" => $reviewed["external_title"],
                "term_code" => $termRow["code"],
                "equivalency" => array_intersect_key(
                    $reviewed,
                    array_flip([
                        "starts_on",
                        "ends_on",
                        "minimum_grade_rank",
                        "credits_milli",
                        "grade_id",
                        "awarded_grade",
                    ]),
                ),
                "grade_rank" => $rank,
            ];
            $credit = new TransferCreditFacts([
                "id" => $creditId->value,
                "student_id" => $student->value,
                "course_id" => $rule->institutionalCourseId->value,
                "term_id" => $term->value,
                "source_id" => $id->value,
                "credit_type" => "transfer",
                "course_code" => $definition->code,
                "course_title" => $definition->text->transcriptTitle ?? $definition->title,
                "attempted_milli" => $rule->creditThousandths,
                "completed_milli" => $rule->creditThousandths,
                "grade_points_milli" => $grade["counts_gpa"]
                    ? intdiv($rule->creditThousandths * $grade["points_milli"], 1000)
                    : 0,
                "grade_id" => $grade["id"],
                "status" => "A",
                "version" => 0,
            ]);
            $event = TransferCreditWasEstablished::occur(
                new TransferCreditId($id->value),
                [
                    "decision_id" => $request->operation->value,
                    "provenance" => "award",
                    "source" => $source,
                    "credit" => $credit->facts,
                    "grade" => $grade,
                ],
                [
                    '__aggregate_type' => 'transfer_credit',
                    'course_version_id' => $courseVersion->value,
                    'receiving_assignment_id' => $assignment->value,
                    'opening_request' => $request->fingerprint($actor),
                ],
            )->withPlayhead(1);
            $this->history->append(
                $this->stream($id),
                $request->operation,
                0,
                new EventContext(
                    $actor,
                    $this->clock->now(),
                    $request->operation,
                    reason: "Transfer credit awarded from the reviewed equivalency.",
                ),
                [$event],
            );
            $root = TransferCredit::root(new TransferCreditId($id->value));
            $root->acceptHistorical($event);
            $this->records->create(
                $root->source() ?? throw new CorruptHistoryException(),
                $root->credit() ?? throw new CorruptHistoryException(),
                $publication,
            );
            $this->pursuits->attributeNew($credit->facts, $assignment, $actor);
            return new TransferAwardAcceptance($creditId, $id, $request->operation, 0, $request->operation, [
                'primary' => $selection, 'pursuit' => $pursuit, 'pursuit_version' => $pursuitVersion,
                'term' => $termRow, 'grade' => $grade, 'course' => $publication,
                'completed_on' => $completed->format('Y-m-d'),
                'scope' => $this->pursuits->load($creditId, $budget)->projection(),
            ]);
        });
    }

    /** Caller authorizes both registrar duties and locks the selected student before reading this receipt. */
    public function openingReceipt(
        TransferAwardRequest $request,
        EntityId $actor,
        HistoryReadBudget $budget,
    ): ?TransferAwardAcceptance {
        $this->actor($actor);
        $award = $request->awardId();
        $root = TransferCredit::root(new TransferCreditId($award->value));
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream($award), $cursor);
            foreach ($page->events as $stored) {
                $root->acceptHistorical($stored->event);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($root->playhead() === 0) {
            if ($this->records->mapping($award) !== null) {
                throw new CorruptHistoryException();
            }
            return null;
        }
        $this->verify($award, $root);
        if (
            $root->originalOpeningRequest() === null
            || !hash_equals($root->originalOpeningRequest(), $request->fingerprint($actor))
        ) {
            throw new \Domain\Shared\Exception\ConcurrentModificationException(trans(
                'This confirmation belongs to a different or unknown original transfer request. '
                . 'Retry the unchanged original confirmation or review the existing award.'
            ));
        }
        if ($this->history->verifyOperation($request->operation) !== 1) {
            throw new CorruptHistoryException();
        }
        $credit = $root->credit() ?? throw new CorruptHistoryException();
        $budget->checkTime();
        return new TransferAwardAcceptance(
            new EntityId($credit['id']),
            $award,
            new EntityId($root->decision() ?? throw new CorruptHistoryException()),
            $credit['version'],
            $request->operation,
            null,
        );
    }

    /** Recheck the actual accepted state after the caller's mandatory audit, before committing its unit of work. */
    public function assertAcceptance(
        EntityId $student,
        #[\SensitiveParameter] TransferAwardAcceptance $accepted,
        HistoryReadBudget $budget,
    ): void {
        $this->assertCurrentDecision($student, $accepted->award, $accepted->decision, $accepted->version, $budget);
        if ($this->history->verifyOperation($accepted->openingOperation) !== 1) {
            throw new CorruptHistoryException();
        }
        $budget->checkTime();
        $sources = $accepted->newSources;
        if ($sources === null) {
            return;
        }
        $pursuit = $this->students->assignment($sources['pursuit']->id);
        $primary = $this->primary->documentContext($this->admissions->student($student), $budget);
        $version = $this->statuses->verify($pursuit, $budget);
        $grade = GradeSnapshot::fromRow($this->grades->byCode(
            $sources['grade']['code'],
            $student,
            assignment: $pursuit->id,
            budget: $budget,
        ))->facts;
        $course = $sources['course'];
        $publication = $this->courses->version($course->courseId, $course->versionId, $budget);
        $scope = $this->pursuits->load($accepted->credit, $budget)->projection();
        $this->completionDate($sources['completed_on']);
        if (
            $pursuit != $sources['pursuit'] || $version !== $sources['pursuit_version']
            || $primary !== $sources['primary'] || $grade !== $sources['grade']
            || $this->records->term(new EntityId($sources['term']['id']), lock: true) !== $sources['term']
            || $publication->describe() !== $course->describe() || $scope !== $sources['scope']
        ) {
            throw new \Domain\Shared\Exception\ConcurrentModificationException(trans(
                'The accepted transfer award or its academic setup changed. Review the award again.'
            ));
        }
        $budget->checkTime();
    }

    public function completedThrough(): string
    {
        return $this->clock->now()->format('Y-m-d');
    }

    private function completionDate(string $completed): void
    {
        if ($completed > $this->completedThrough()) {
            throw new \Domain\Shared\Exception\ValidationException([
                ['field' => 'completed_on', 'message' => trans(
                    'Use an actual external course completion date no later than today.'
                )],
            ]);
        }
    }
    /** Authorized callers may use the retained source labels, never today's labels as earlier facts.
     * @param array<string,mixed> $record
     * @return array<string,mixed> */
    public function verified(#[\SensitiveParameter] array $record, ?HistoryReadBudget $budget = null): array
    {
        $root = $this->load(new EntityId($record["id"]), $budget);
        $known = $root->playhead() > 0;
        if ($known) {
            $s = $root->source() ?? throw new CorruptHistoryException();
            $record = array_replace(
                $record,
                array_intersect_key(
                    $s,
                    array_flip([
                        "institution_id",
                        "institution_code",
                        "institution_name",
                        "external_course_id",
                        "external_code",
                        "external_title",
                        "course_id",
                        "term_id",
                        "term_code",
                        "completed_on",
                    ]),
                ),
            );
            if (isset($s['imported'])) {
                $record['source_kind'] = 'imported';
                $record['imported'] = array_intersect_key($s['imported'], array_flip([
                    'source', 'source_record', 'recorded_grade',
                ]));
            }
            if (isset($s['internal'])) {
                $record['source_kind'] = 'same_institution';
                $record['receiving_assignment_id'] = $s['internal']['receiving_assignment_id'];
            }
            $record["credit"] = $root->credit();
            $display = $root->display();
            $record["grade_code"] = $display["grade_code"];
            $record["counts_gpa"] = $display["counts_gpa"];
        }
        $record["retained_grade_id"] = $root->grade()["id"] ?? $record["credit"]["grade_id"];
        $record["academic_on"] = $root->academicOn();
        $record["course_version_id"] = $root->courseVersion();
        $record["history_recorded"] = $known;
        $record["earlier_history_unknown"] = !$known || $root->provenance() === "observed_existing";
        $record["effective_on_default"] = $this->clock->now()->format("Y-m-d");
        return $record;
    }
    /** Internal audit input, after the caller authorizes and locks the student.
     * @return array<string,mixed>
     */
    public function auditFacts(EntityId $credit, EntityId $student, ?HistoryReadBudget $budget = null): array
    {
        $facts = $this->records->credit($credit);
        if ($facts["student_id"] !== $student->value) {
            throw new \Domain\Shared\Exception\AccessDeniedException(
                "The transfer record belongs to another student.",
            );
        }
        $award = new EntityId($facts["source_id"]);
        $row = $this->records->award($award);
        if (
            $row["student_id"] !== $student->value ||
            $row["credit_id"] !== $credit->value ||
            $row["term_id"] !== $facts["term_id"]
        ) {
            throw new CorruptHistoryException();
        }
        $root = $this->load($award, $budget);
        return [
            "credit" => $root->credit() ?? $facts,
            "grade" => $facts["grade_id"] === null ? null : $root->grade(),
            "history_recorded" => $root->playhead() > 0,
            "earlier_history_unknown" =>
                $root->playhead() === 0 || $root->provenance() === "observed_existing",
            "history_version" => $root->playhead(),
            "section_version_id" => null,
            "completed_on" => $root->source()["completed_on"] ?? $row["completed_on"],
            "academic_on" => $root->academicOn(),
            "course_version_id" => $root->courseVersion(),
            "retained_term_code" => $root->source()["term_code"] ?? null,
            'transfer_institution_id' => $root->source()['institution_id'] ?? null,
            ...isset($root->source()['imported']) ? ['imported' => array_intersect_key(
                $root->source()['imported'],
                array_flip(['source', 'source_record']),
            )] : [],
            ...isset($root->source()['internal']) ? ['transfer_source' => 'same_institution',
                'receiving_assignment_id' => $root->source()['internal']['receiving_assignment_id']] : [],
        ];
    }
    /**
     * Called inside the authorized correction's unit of work, after its review revision is checked.
     * @param array<string,mixed> $record
     * @param array<string,mixed>|null $grade
     * @throws TypeException
     */
    public function change(
        #[\SensitiveParameter] array $record,
        #[\SensitiveParameter] AwardChange $change,
        #[\SensitiveParameter] ?array $grade,
        EntityId $actor,
        EntityId $operation,
        DateTimeImmutable $effective,
        ?HistoryReadBudget $budget = null,
        #[\SensitiveParameter] ?array $receiptEvidence = null,
    ): void {
        $root = $this->observe($record, $actor, $operation, $budget);
        $id = new EntityId($record["id"]);
        $before = $this->records->credit(new EntityId($record["credit"]["id"]));
        $event = TransferCreditWasChanged::occur(
            new TransferCreditId($id->value),
            [
                "decision_id" => $operation->value,
                "previous_decision_id" => $root->decision(),
                "action" => $change->kind,
                "credits_milli" => $change->credits,
                "grade" => $grade === null ? null : GradeSnapshot::fromRow($grade)->facts,
            ],
            ["__aggregate_type" => "transfer_credit"] +
                ($receiptEvidence === null ? [] : ["correction_receipt" => $receiptEvidence]),
        )->withPlayhead($root->playhead() + 1);
        $this->history->append(
            $this->stream($id),
            $operation,
            $root->playhead(),
            new EventContext(
                $actor,
                $effective,
                $operation,
                new EntityId($root->decision() ?? throw new CorruptHistoryException()),
                $change->reason,
            ),
            [$event],
        );
        $root->acceptHistorical($event);
        $facts = $root->credit() ?? throw new CorruptHistoryException();
        $this->records->project($facts, $before["version"]);
        $this->records->track($root->source() ?? throw new CorruptHistoryException(), $facts);
    }
    /**
     * Internal: caller authorizes, locks and verifies the reviewed current record before observing it.
     * @param array<string,mixed> $record
     * @throws TypeException
     */
    public function observe(
        #[\SensitiveParameter] array $record,
        EntityId $actor,
        EntityId $operation,
        ?HistoryReadBudget $budget = null,
    ): TransferCredit {
        $this->actor($actor);
        $id = new EntityId($record["id"]);
        $root = $this->load($id, $budget);
        $before = $this->records->credit(new EntityId($record["credit"]["id"]));
        if ($root->playhead() === 0) {
            $observation = PublishedGradeId::forVersion($operation, "transfer.observation." . $id->value);
            $s = array_intersect_key(
                $record,
                array_flip([
                    "student_id",
                    "equivalency_id",
                    "course_id",
                    "term_id",
                    "completed_on",
                    "institution_id",
                    "institution_code",
                    "institution_name",
                    "external_course_id",
                    "external_code",
                    "external_title",
                    "term_code",
                ]),
            );
            $s += ["award_id" => $id->value, "equivalency" => null, "grade_rank" => null];
            $base = TransferCreditWasEstablished::occur(
                new TransferCreditId($id->value),
                [
                    "decision_id" => $observation->value,
                    "provenance" => "observed_existing",
                    "source" => $s,
                    "credit" => $before,
                    "grade" =>
                        $before["grade_id"] === null
                            ? null
                            : GradeSnapshot::fromRow(
                                $this->grades->snapshot(new EntityId($before["grade_id"])),
                            )->facts,
                ],
                ["__aggregate_type" => "transfer_credit"],
            )->withPlayhead(1);
            $this->history->append(
                $this->stream($id),
                $observation,
                0,
                new EventContext(
                    $actor,
                    $this->clock->now(),
                    $operation,
                    reason: "Existing transfer facts observed before a reviewed correction; " .
                        "earlier decision context is unknown.",
                ),
                [$base],
            );
            $root->acceptHistorical($base);
        }
        return $root;
    }
    /**
     * Reconstruct only the requested receipt decisions in one bounded replay.
     * @param list<string> $operations
     * @return array<string,array<string,mixed>>
     * @throws TypeException
     */
    public function details(EntityId $award, array $operations, ?HistoryReadBudget $budget = null): array
    {
        if (count($operations) > 52) {
            throw new \InvalidArgumentException("Use a bounded correction history page.");
        }
        $wanted = array_fill_keys($operations, true);
        $items = [];
        $root = TransferCredit::root(new TransferCreditId($award->value));
        $budget ??= new HistoryReadBudget();
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream($award), $cursor);
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $before = $root->credit() === null ? null : $root->display();
                $root->acceptHistorical($event);
                $p = $event->payload();
                if ($event instanceof TransferCreditWasChanged && isset($wanted[$p["decision_id"]])) {
                    $items[$p["decision_id"]] = [
                        "before" => $before,
                        "after" => $root->display(),
                        "reason" => $stored->context->reason,
                        "effective_at" => $stored->context->describe()["effective_at"],
                        "history_source" => "journal",
                        "actor_id" => $stored->context->actor?->value,
                        "action" => $p["action"],
                    ];
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $this->verify($award, $root);
        return $items;
    }
    /** Caller must authorize and verify the award under the student lock before reading a decision. */
    public function decisionEvent(EntityId $award, EntityId $operation, HistoryReadBudget $budget): ?StoredEvent
    {
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream($award), $cursor);
            foreach ($page->events as $event) {
                if (($event->event->payload()["decision_id"] ?? null) === $operation->value) {
                    return $event;
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return null;
    }

    /**
     * Read-only receipt of one accepted decision, in the event store's receipt shape.
     *
     * Caller must authorize and hold the student lock. Matches only the original actor's
     * decision with the reviewed reason and records nothing.
     *
     * @param list<class-string> $kinds
     * @return array{operation_id: string, first_version: int, last_version: int, event_ids: list<string>}
     */
    public function decisionReceipt(
        EntityId $award,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
        array $kinds,
        HistoryReadBudget $budget,
    ): array {
        $stored = $this->decisionEvent($award, $operation, $budget);
        if (
            $stored === null
            || !in_array($stored->event::class, $kinds, true)
            || $stored->operation?->value !== $operation->value
            || $stored->context->actor?->value !== $actor->value
            || $stored->context->reason !== $reason
        ) {
            throw new \Domain\Shared\Exception\RecordNotFoundException(
                trans('The transfer decision was not found.')
            );
        }
        if ($this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
        $version = $stored->event->playhead();

        return [
            'operation_id' => $operation->value,
            'first_version' => $version,
            'last_version' => $version,
            'event_ids' => [(string) $stored->event->eventId()],
        ];
    }

    public function verifyDecisionOperation(EntityId $operation): void
    {
        $this->history->verifyOperation($operation);
    }

    /** Internal command/read context; caller must authorize and hold the student lock.
     * @return array{TransferCredit,array<string,mixed>}
     */
    public function decisionRecord(EntityId $student, EntityId $award, HistoryReadBudget $budget): array
    {
        $row = $this->records->award($award);
        if ($row["student_id"] !== $student->value) {
            throw new \Domain\Shared\Exception\AccessDeniedException(
                "The transfer award belongs to another student.",
            );
        }
        $root = $this->load($award, $budget);
        $credit = $root->credit() ?? $this->records->credit(new EntityId($row["credit_id"]));
        if (
            $credit["student_id"] !== $student->value ||
            $credit["source_id"] !== $award->value ||
            $credit["id"] !== $row["credit_id"] ||
            $credit["term_id"] !== $row["term_id"]
        ) {
            throw new CorruptHistoryException();
        }
        return [$root, $credit];
    }

    /** Final new-command guard under the caller's student lock and shared replay allowance. */
    public function assertCurrentDecision(
        EntityId $student,
        EntityId $award,
        EntityId $operation,
        int $creditVersion,
        HistoryReadBudget $budget,
    ): void {
        [$root, $credit] = $this->decisionRecord($student, $award, $budget);
        $budget->checkTime();
        if ($root->decision() !== $operation->value || $credit['version'] !== $creditVersion) {
            throw new \Domain\Shared\Exception\ConcurrentModificationException(
                trans('The accepted transfer award changed during confirmation. Review its current record again.'),
            );
        }
    }
    /**
     * @throws TypeException
     */
    private function load(EntityId $award, ?HistoryReadBudget $budget = null): TransferCredit
    {
        $root = TransferCredit::root(new TransferCreditId($award->value));
        $budget ??= new HistoryReadBudget();
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream($award), $cursor);
            foreach ($page->events as $stored) {
                $root->acceptHistorical($stored->event);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $this->verify($award, $root);
        return $root;
    }
    private function verify(EntityId $award, TransferCredit $root): void
    {
        $m = $this->records->mapping($award);
        $c = $root->credit();
        if ($c === null) {
            if ($m !== null) {
                throw new CorruptHistoryException();
            }
            $row = $this->records->award($award);
            if (
                $this->records->courseVersion(new EntityId($row["credit_id"])) !== null ||
                $row["corrected_completed_on"] !== null
            ) {
                throw new CorruptHistoryException();
            }
            return;
        }
        if (
            $m === null || count($m) !== 3 || $m["credit_id"] !== $c["id"] ||
            $m["student_id"] !== $c["student_id"]
        ) {
            throw new CorruptHistoryException();
        }
        $this->verifyAwardProjection($award, $root);
    }

    /** Validate the retained award and credit independently of the disposable stream route. */
    public function verifyAwardProjection(EntityId $award, TransferCredit $root): void
    {
        $this->verifyAwardFacts($award, $root);
        $credit = $root->credit() ?? throw new CorruptHistoryException();
        if ($this->records->courseVersion(new EntityId($credit["id"]))?->value !== $root->courseVersion()) {
            throw new CorruptHistoryException();
        }
    }

    /** Check the award and credit without treating the separate course-version link as a source. */
    public function verifyAwardFacts(EntityId $award, TransferCredit $root): void
    {
        if ((string) $root->aggregateId() !== $award->value) {
            throw new CorruptHistoryException();
        }
        $c = $root->credit() ?? throw new CorruptHistoryException();
        $s = $root->source() ?? throw new CorruptHistoryException();
        $a = $this->records->award($award);
        if (isset($s['internal'])) {
            $i = $s['internal'];
            $person = $this->admissions->student(new EntityId($c['student_id']))->personId;
            if ($i['person']['person_id'] !== $person->value) {
                throw new CorruptHistoryException();
            }
            $row = $this->records->internal($award) ?? throw new CorruptHistoryException();
            $keys = ['source_credit_id', 'source_pursuit_id', 'source_credential_id', 'receiving_assignment_id'];
            foreach ($keys as $key) {
                if ($row[$key] !== $i[$key]) {
                    throw new CorruptHistoryException();
                }
            }
            if ($a['source_kind'] !== 'same_institution' || $row['lineage_hash'] !== InternalTransferSource::hash($i)) {
                throw new CorruptHistoryException();
            }
        } elseif (isset($s['imported'])) {
            $row = $this->records->imported($award) ?? throw new CorruptHistoryException();
            if (
                $a['source_kind'] !== 'imported' ||
                $row['lineage_hash'] !== ImportedTransferSource::hash($s['imported'])
            ) {
                throw new CorruptHistoryException();
            }
        } elseif ($a['source_kind'] !== 'external') {
            throw new CorruptHistoryException();
        }

        if (
            $a["credit_id"] !== $c["id"] ||
            $a["student_id"] !== $c["student_id"] ||
            $a["equivalency_id"] !== $s["equivalency_id"] ||
            $a["term_id"] !== $c["term_id"] ||
            $a["completed_on"] !== $root->originalCompletedOn() ||
            ($a["corrected_completed_on"] ?? $a["completed_on"]) !== $s["completed_on"] ||
            !$this->same($this->records->credit(new EntityId($c["id"])), $c)
        ) {
            throw new CorruptHistoryException();
        }
    }
    /**
     * @param array<string,mixed> $a
     * @param array<string,mixed> $b */
    private function same(array $a, array $b): bool
    {
        if (count($a) !== count($b)) {
            return false;
        }
        foreach ($a as $key => $v) {
            if (!array_key_exists($key, $b) || $b[$key] !== $v) {
                return false;
            }
        }
        return true;
    }
    private function actor(EntityId $actor): void
    {
        if ($actor->value !== $this->access->authenticatedUserId()->value) {
            throw new \Domain\Shared\Exception\AccessDeniedException("The transfer decision actor changed.");
        }
    }
    /**
     * Internal curated choices; the calling transfer workflow authorizes its staff scope.
     * @return array<string,mixed>
     */
    public function courseChoices(EntityId $course, ?string $cursor = null): array
    {
        return $this->courses->page($course, $cursor);
    }
    /**
     * @throws TypeException
     */
    private function stream(EntityId $id): StreamReference
    {
        return new StreamReference(new TransferCreditId($id->value), "transfer_credit");
    }
}
