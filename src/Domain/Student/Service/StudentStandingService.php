<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Advising\Service\AdvisorProgressAccess;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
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
use Domain\Student\Event\StudentStandingWasRecorded;
use Domain\Student\Event\StudentStandingWasCorrected;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Repository\StudentStandingRepository;
use Domain\Student\StudentStanding;
use Domain\Student\ValueObject\StandingPeriods;
use Domain\Student\ValueObject\StudentStandingId;

use function Codefy\Framework\Helpers\trans;

final readonly class StudentStandingService
{
    public const string MANAGE = "sis:standing:manage";
    public const string CORRECT = "sis:standing:correct";
    public const string CONFIGURE = "sis:standing:configure";

    public function __construct(
        private StudentStandingRepository $records,
        private AdmissionsRepository $admissions,
        private StudentRecordRepository $students,
        private StudentProgramStatusLedger $programs,
        private StudentPrimaryProgramLedger $primary,
        private HistoricalEventStore $history,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proofs,
        private AdvisorProgressAccess $advisors,
        private StudentStandingLedger $ledger,
        private StandingProposalService $proposals,
        private \Domain\Student\Repository\StandingProposalTermRepository $proposalTerms,
        private StandingNotifications $notifications,
        private MessageCipher $cipher,
    ) {
    }

    public function definitions(string $search = "", ?EntityId $after = null, bool $setup = false): array
    {
        $permission = $setup ? self::CONFIGURE : self::MANAGE;
        $actor = $this->authorize($permission);
        if (
            !mb_check_encoding($search, "UTF-8") ||
            mb_strlen($search) > 80 ||
            preg_match('/[\x00-\x1F\x7F]/', $search)
        ) {
            throw new ValidationException([
                ["field" => "search", "message" => "Use a search of up to eighty characters."],
            ]);
        }
        $result = $this->records->definitions(trim($search), $after, !$setup);
        $this->authorize($permission, $actor);
        return $result;
    }

    public function saveDefinition(
        ?EntityId $id,
        string $code,
        string $title,
        bool $active,
        ?int $version,
        EntityId $operation,
    ): array {
        $actor = $this->authorize(self::CONFIGURE);
        [$code, $title] = $this->definitionInput($id, $code, $title, $version);
        return $this->transactions->run(function () use (
            $id,
            $code,
            $title,
            $active,
            $version,
            $actor,
            $operation,
        ): array {
            $this->records->lockDefinitionAuthor($actor);
            $this->authorize(self::CONFIGURE, $actor);
            $command = $this->definitionCommand($id, $code, $title, $active, $version);
            $receipt = $this->records->definitionReceipt($operation);
            if ($receipt !== null) {
                [$original, $definition] = $this->savedReceipt($receipt, $actor, $command);
                $current = $this->records->definition($definition);
                $this->audit->record($actor, 'standing.definition_receipt_read', $definition);
                $this->authorize(self::CONFIGURE, $actor);
                if (
                    $receipt !== $this->records->definitionReceipt($operation)
                    || $current !== $this->records->definition($definition)
                ) {
                    throw new ConcurrentModificationException(
                        trans('The standing save receipt changed. Retry its read.')
                    );
                }
                return $original;
            }
            if ($id !== null) {
                $this->records->lockDefinition($id);
            }
            $id ??= EntityId::generate();
            $result = $this->records->saveDefinition($id, $code, $title, $active, $version);
            $receipt = ['id' => $operation->value, 'definition_id' => $id->value, 'actor_id' => $actor->value];
            $receipt['protected_data'] = $this->cipher->seal(json_encode([
                'header' => $receipt, 'command' => $command, 'result' => $result,
                'recorded_at' => $this->clock->now()->format('Y-m-d\TH:i:sP'),
            ], JSON_THROW_ON_ERROR));
            $this->records->recordDefinitionReceipt($receipt);
            $this->audit->record(
                $actor,
                $version === null ? "standing.definition_created" : "standing.definition_updated",
                $id,
            );
            $this->authorize(self::CONFIGURE, $actor);
            if (
                $result !== $this->records->definition($id)
                || $receipt !== $this->records->definitionReceipt($operation)
            ) {
                throw new ConcurrentModificationException("The standing definition changed during saving.");
            }
            return $result;
        });
    }

    /**
     * Read back a confirmed definition save without recording anything.
     *
     * It runs the save's own input checks, locks and receipt matching, then returns the result the save recorded.
     *
     * @return array<string,mixed>
     */
    public function savedDefinition(
        ?EntityId $id,
        string $code,
        string $title,
        bool $active,
        ?int $version,
        EntityId $operation,
    ): array {
        $actor = $this->authorize(self::CONFIGURE);
        [$code, $title] = $this->definitionInput($id, $code, $title, $version);
        return $this->transactions->run(function () use (
            $id,
            $code,
            $title,
            $active,
            $version,
            $actor,
            $operation,
        ): array {
            $this->records->lockDefinitionAuthor($actor);
            $this->authorize(self::CONFIGURE, $actor);
            $command = $this->definitionCommand($id, $code, $title, $active, $version);
            $receipt = $this->records->definitionReceipt($operation)
                ?? throw new RecordNotFoundException(trans('Saved standing definition not found.'));
            [$original] = $this->savedReceipt($receipt, $actor, $command);
            $this->authorize(self::CONFIGURE, $actor);
            return $original;
        });
    }

    /** @return array{0: string, 1: string} */
    private function definitionInput(?EntityId $id, string $code, string $title, ?int $version): array
    {
        $code = strtoupper(trim($code));
        $title = trim($title);
        try {
            StandingPeriods::label($code, $title);
        } catch (\InvalidArgumentException $invalid) {
            throw new ValidationException([["field" => "code", "message" => $invalid->getMessage()]]);
        }
        if (($id === null) !== ($version === null) || ($version !== null && ($version < 1 || $version >= 2147483646))) {
            throw new ConcurrentModificationException("Reload the standing definition before saving.");
        }
        return [$code, $title];
    }

    private function definitionCommand(?EntityId $id, string $code, string $title, bool $active, ?int $version): string
    {
        return hash('sha256', json_encode(
            [$id?->value, $code, $title, $active, $version],
            JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Match a stored definition receipt to this staff member and instruction, and lock its definition.
     *
     * @return array{0: array<string,mixed>, 1: EntityId}
     */
    private function savedReceipt(#[\SensitiveParameter] array $receipt, EntityId $actor, string $command): array
    {
        if ($receipt['actor_id'] !== $actor->value) {
            throw new AccessDeniedException();
        }
        $original = $this->definitionReceipt($receipt, $command);
        $definition = new EntityId($original['id']);
        $this->records->lockDefinition($definition);
        return [$original, $definition];
    }

    public function definition(EntityId $id): array
    {
        $actor = $this->authorize(self::CONFIGURE);
        $result = $this->records->definition($id);
        $this->authorize(self::CONFIGURE, $actor);
        return $result;
    }

    private function definitionReceipt(#[\SensitiveParameter] array $receipt, string $command): array
    {
        try {
            if (!is_string($receipt['protected_data']) || strlen($receipt['protected_data']) > 8192) {
                throw new \InvalidArgumentException();
            }
            $data = json_decode($this->cipher->open($receipt['protected_data']), true, 8, JSON_THROW_ON_ERROR);
            unset($receipt['protected_data']);
            if (
                !is_array($data) || count($data) !== 4 || ($data['header'] ?? null) !== $receipt
                || !is_string($data['command'] ?? null) || !hash_equals($data['command'], $command)
                || !is_array($data['result'] ?? null) || count($data['result']) !== 5
                || ($data['result']['id'] ?? null) !== $receipt['definition_id']
                || !is_bool($data['result']['active'] ?? null) || !is_int($data['result']['version'] ?? null)
                || $data['result']['version'] < 1 || !is_string($data['recorded_at'] ?? null)
            ) {
                throw new \InvalidArgumentException();
            }
            new EntityId($data['result']['id']);
            StandingPeriods::label($data['result']['code'] ?? null, $data['result']['title'] ?? null);
            return $data['result'];
        } catch (\Throwable) {
            throw new ConcurrentModificationException(
                trans('The standing save receipt does not match this instruction.')
            );
        }
    }

    public function view(EntityId $student, EntityId $pursuit): array
    {
        $actor = $this->staff();
        [$s, $p] = $this->scope($student, $pursuit);
        $root = $this->ledger->load($student, $pursuit);
        $result = [
            'student_id' => $student->value,
            'pursuit_id' => $pursuit->value,
            "rows" => $root->rows(),
            "revision" => $this->revision($s, $p, $root),
            "program" => $this->students->program($p->programId),
            "status" => $p->status,
            "version" => $root->playhead(),
            "known_history" => $root->playhead() > 0,
            "editable" => $this->canEdit($s, $p),
            "historical_correction" => $p->status === "closed",
        ];
        $this->staff($actor);
        return $result;
    }

    public function review(
        EntityId $student,
        EntityId $pursuit,
        #[\SensitiveParameter] array $rows,
        string $revision,
        #[\SensitiveParameter] string $reason,
        bool $historicalEvidence = false,
        #[\SensitiveParameter] ?array $proposal = null,
    ): array {
        $actor = $this->staff();
        $next = $this->validateRows($rows);
        $this->reason($reason);
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $next,
            $revision,
            $reason,
            $actor,
            $historicalEvidence,
            $proposal,
        ): array {
            $this->students->lock($student);
            if ($proposal !== null) {
                // Standing lock order: student, proposal policy, then definitions in identity order.
                $this->proposals->lockPolicy();
            }
            $this->lockDefinitions($next->rows);
            [$s, $p] = $this->scope($student, $pursuit);
            $this->writable($s, $p, $historicalEvidence);
            $root = $this->ledger->load($student, $pursuit);
            $this->unchanged($revision, $s, $p, $root);
            $this->eligible($root->rows(), $next->rows);
            $this->proposalEvidence(
                $student,
                $pursuit,
                $next,
                $root->rows(),
                $proposal,
                new HistoryReadBudget(maximumBytes: 4_194_304, maximumMilliseconds: 5000)
            );
            if ($root->rows() === $next->rows) {
                throw new ValidationException([
                    ["field" => "rows", "message" => "Change a standing or its dates before reviewing."],
                ]);
            }
            $operation = EntityId::generate();
            $intent = $this->intent(
                $student,
                $pursuit,
                $next,
                $revision,
                trim($reason),
                $historicalEvidence,
                $proposal
            );
            $this->staff($actor);
            return [
                'student_id' => $student->value,
                'pursuit_id' => $pursuit->value,
                "operation_id" => $operation->value,
                "rows" => $next->rows,
                "revision" => $revision,
                "before" => $root->rows(),
                "after" => $next->rows,
                "reason" => trim($reason),
                "historical_evidence" => $historicalEvidence,
                ...$proposal === null ? [] : ["proposal" => $proposal],
                "review_token" => $this->proofs->issue(
                    "standing",
                    "registrar",
                    $pursuit,
                    $actor,
                    $operation,
                    $intent,
                ),
            ];
        });
    }

    public function commit(
        EntityId $student,
        EntityId $pursuit,
        EntityId $operation,
        #[\SensitiveParameter] array $rows,
        string $revision,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $token,
        bool $historicalEvidence = false,
        #[\SensitiveParameter] ?array $proposal = null,
    ): array {
        $actor = $this->staff();
        $next = $this->validateRows($rows);
        $this->reason($reason);
        $intent = $this->intent($student, $pursuit, $next, $revision, trim($reason), $historicalEvidence, $proposal);
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $operation,
            $next,
            $revision,
            $reason,
            $token,
            $actor,
            $intent,
            $historicalEvidence,
            $proposal,
        ): array {
            [$receipt, $s, $p, $root] = $this->accepted($student, $pursuit, $operation, $token, $actor, $intent);
            if ($receipt !== null) {
                return $receipt;
            }
            $this->writable($s, $p, $historicalEvidence);
            $this->unchanged($revision, $s, $p, $root);
            if ($proposal !== null) {
                // Standing lock order: student, proposal policy, then definitions in identity order.
                $this->proposals->lockPolicy();
            }
            $this->lockDefinitions($next->rows);
            $this->eligible($root->rows(), $next->rows);
            $proposalBudget = new HistoryReadBudget(maximumBytes: 4_194_304, maximumMilliseconds: 5000);
            $proposalEvidence = $this->proposalEvidence(
                $student,
                $pursuit,
                $next,
                $root->rows(),
                $proposal,
                $proposalBudget
            );
            if ($root->rows() === $next->rows) {
                throw new ConcurrentModificationException(
                    "Review a changed standing list before confirming.",
                );
            }
            $eventClass =
                $p->status === "closed"
                    ? StudentStandingWasCorrected::class
                    : StudentStandingWasRecorded::class;
            $event = $eventClass
                ::occur(
                    new StudentStandingId($pursuit->value),
                    [
                        "student_id" => $student->value,
                        "pursuit_id" => $pursuit->value,
                        "operation_id" => $operation->value,
                        "previous_operation_id" => $root->operation(),
                        "before_hash" => new StandingPeriods($root->rows())->fingerprint(),
                        "rows" => $next->rows,
                        "intent" => $intent,
                    ] + ($p->status === "closed" ? ["historical_evidence" => true] : []),
                    ["__aggregate_type" => "student_standing"]
                        + ($proposalEvidence === null ? [] : ["standing_proposal_evidence" => $proposalEvidence]),
                )
                ->withPlayhead($root->playhead() + 1);
            $this->history->append(
                $this->stream($pursuit),
                $operation,
                $root->playhead(),
                new EventContext($actor, $this->clock->now(), $operation, reason: trim($reason)),
                [$event],
            );
            $this->records->project($student, $pursuit, $next->rows);
            $notification = $this->notifications->record($s, $p, $operation, $root->playhead() + 1);
            $this->audit->record(
                $actor,
                $p->status === "closed" ? "student.standing_corrected" : "student.standing_recorded",
                $student,
            );
            $this->staff($actor);
            [$s, $p] = $this->scope($student, $pursuit);
            $this->writable($s, $p, $historicalEvidence);
            $this->unchanged($revision, $s, $p, $root);
            $this->proofs->validate($token, "standing", "registrar", $pursuit, $actor, $operation, $intent);
            $this->eligible($root->rows(), $next->rows);
            $freshProposal = $this->proposalEvidence(
                $student,
                $pursuit,
                $next,
                $root->rows(),
                $proposal,
                $proposalBudget
            );
            if (
                \Domain\Student\ValueObject\StandingProposalRules::hash([$freshProposal])
                !== \Domain\Student\ValueObject\StandingProposalRules::hash([$proposalEvidence])
            ) {
                throw new ConcurrentModificationException(\Codefy\Framework\Helpers\trans_html(
                    'The standing proposal source changed. Calculate and review it again.'
                ));
            }
            $verified = $this->ledger->latest($student, $pursuit);
            if ($verified === null || $verified->event->payload()["operation_id"] !== $operation->value) {
                throw new CorruptHistoryException();
            }
            $root->accept($verified);
            $this->notifications->verify($notification);
            return $root->receipt($operation, $actor, $intent) ?? throw new CorruptHistoryException();
        });
    }

    /**
     * Record an office's changed standing for one period after a correction review, as a new decision in the same
     * pursuit stream. The earlier decision and its GPA evidence stay in history. A closed pursuit uses the
     * historical-correction event and duty. The caller owns the review record and passes its reasoned instruction.
     *
     * @return array{operation_id: string, version: int, status: string}
     */
    public function reviseForCorrectionReview(
        EntityId $student,
        EntityId $pursuit,
        EntityId $period,
        EntityId $definition,
        #[\SensitiveParameter] string $reason,
        int $expectedVersion,
        EntityId $operation,
        EntityId $review,
    ): array {
        $actor = $this->staff();
        $this->reason($reason);
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $period,
            $definition,
            $reason,
            $expectedVersion,
            $operation,
            $review,
            $actor,
        ): array {
            $this->students->lock($student);
            [$s, $p] = $this->scope($student, $pursuit);
            $closed = $p->status === 'closed';
            $this->writable($s, $p, $closed);
            $root = $this->ledger->load($student, $pursuit);
            if ($root->playhead() !== $expectedVersion) {
                throw new ConcurrentModificationException(
                    \Codefy\Framework\Helpers\trans_html(
                        'This standing changed after the review was opened. Reload it.'
                    ),
                );
            }
            $label = $this->records->definition($definition);
            $found = false;
            $rows = array_map(static function (array $row) use ($period, $label, &$found): array {
                if ($row['id'] !== $period->value) {
                    return $row;
                }
                $found = true;
                return array_replace($row, [
                    'definition_id' => $label['id'], 'code' => $label['code'], 'title' => $label['title'],
                ]);
            }, $root->rows());
            if (!$found) {
                throw new ConcurrentModificationException(
                    \Codefy\Framework\Helpers\trans_html('This standing period is no longer recorded. Reload it.'),
                );
            }
            $next = $this->validateRows($rows);
            if ($next->rows === $root->rows()) {
                throw new ValidationException([['field' => 'definition_id', 'message' =>
                    \Codefy\Framework\Helpers\trans_html(
                        'Choose a different standing, or keep the earlier standing.'
                    )]]);
            }
            $this->lockDefinitions($next->rows);
            $this->eligible($root->rows(), $next->rows);
            $intent = hash('sha256', json_encode([
                $student->value, $pursuit->value, 'standing-correction-review', $review->value, $next->rows,
                trim($reason),
            ], JSON_THROW_ON_ERROR));
            $eventClass = $closed ? StudentStandingWasCorrected::class : StudentStandingWasRecorded::class;
            $event = $eventClass::occur(
                new StudentStandingId($pursuit->value),
                [
                    'student_id' => $student->value,
                    'pursuit_id' => $pursuit->value,
                    'operation_id' => $operation->value,
                    'previous_operation_id' => $root->operation(),
                    'before_hash' => new StandingPeriods($root->rows())->fingerprint(),
                    'rows' => $next->rows,
                    'intent' => $intent,
                ] + ($closed ? ['historical_evidence' => true] : []),
                ['__aggregate_type' => 'student_standing'],
            )->withPlayhead($root->playhead() + 1);
            $this->history->append(
                $this->stream($pursuit),
                $operation,
                $root->playhead(),
                new EventContext($actor, $this->clock->now(), $operation, reason: trim($reason)),
                [$event],
            );
            $this->records->project($student, $pursuit, $next->rows);
            $notification = $this->notifications->record($s, $p, $operation, $root->playhead() + 1);
            $this->audit->record(
                $actor,
                $closed ? 'student.standing_corrected' : 'student.standing_recorded',
                $student,
            );
            $this->staff($actor);
            $verified = $this->ledger->latest($student, $pursuit);
            if ($verified === null || $verified->event->payload()['operation_id'] !== $operation->value) {
                throw new CorruptHistoryException();
            }
            $root->accept($verified);
            $this->notifications->verify($notification);
            return $root->receipt($operation, $actor, $intent) ?? throw new CorruptHistoryException();
        });
    }

    /**
     * Read back a confirmed standing decision without recording anything.
     *
     * It runs the confirm's own input checks, lock, proof validation and replay match; a review that was never
     * confirmed, or one confirmed by another staff member, is not found.
     *
     * @return array<string,mixed>
     */
    public function committed(
        EntityId $student,
        EntityId $pursuit,
        EntityId $operation,
        #[\SensitiveParameter] array $rows,
        string $revision,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $token,
        bool $historicalEvidence = false,
        #[\SensitiveParameter] ?array $proposal = null,
    ): array {
        $actor = $this->staff();
        $next = $this->validateRows($rows);
        $this->reason($reason);
        $intent = $this->intent($student, $pursuit, $next, $revision, trim($reason), $historicalEvidence, $proposal);
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $operation,
            $token,
            $actor,
            $intent,
        ): array {
            [$receipt] = $this->accepted($student, $pursuit, $operation, $token, $actor, $intent);
            return $receipt ?? throw new RecordNotFoundException(trans('Saved standing decision not found.'));
        });
    }

    /**
     * Lock the student and match a confirm to its recorded decision, if one exists.
     *
     * @return array{0: ?array<string,mixed>, 1: \Domain\Student\Student, 2: \Domain\Student\StudentProgram,
     *     3: StudentStanding}
     */
    private function accepted(
        EntityId $student,
        EntityId $pursuit,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        EntityId $actor,
        string $intent,
    ): array {
        $this->students->lock($student);
        [$s, $p] = $this->scope($student, $pursuit);
        $root = $this->ledger->load($student, $pursuit);
        $receipt = $root->receipt($operation, $actor, $intent);
        $this->proofs->validate(
            $token,
            "standing",
            "registrar",
            $pursuit,
            $actor,
            $operation,
            $intent,
            $receipt !== null,
        );
        $this->staff($actor);
        return [$receipt, $s, $p, $root];
    }

    public function decisionReceipt(EntityId $student, EntityId $pursuit, EntityId $reference): array
    {
        $actor = $this->staff();
        return $this->transactions->run(function () use ($student, $pursuit, $reference, $actor): array {
            $this->students->lock($student);
            $this->staff($actor);
            $this->scope($student, $pursuit);
            $budget = new HistoryReadBudget(maximumBytes: 4_194_304, maximumMilliseconds: 5000);
            $root = $this->ledger->load($student, $pursuit, $budget, $reference);
            $receipt = $root->selectedReceipt($reference, $actor)
                ?? throw new RecordNotFoundException(trans('Saved standing decision not found.'));
            if ($receipt['historical_correction']) {
                $this->authorize(self::CORRECT, $actor);
            }
            $this->audit->record($actor, 'standing.decision_receipt_read', $pursuit);
            $proposal = $root->selectedProposal($reference, $actor);
            if ($proposal !== null) {
                $receipt['proposal'] = $this->proposals->summary($proposal, $budget);
                if (isset($receipt['proposal']['load'])) {
                    try {
                        $this->authorize(LoadDeterminationService::PERMISSION, $actor);
                    } catch (AccessDeniedException) {
                        $receipt['proposal']['load'] = ['restricted' => true];
                    }
                }
            }
            $this->staff($actor);
            $this->scope($student, $pursuit);
            if ($receipt['historical_correction']) {
                $this->authorize(self::CORRECT, $actor);
            }
            if ($this->history->verifyOperation($reference) !== 1) {
                throw new CorruptHistoryException();
            }
            $budget->checkTime();
            return ['student_id' => $student->value, 'pursuit_id' => $pursuit->value] + $receipt;
        });
    }

    public function propose(EntityId $student, EntityId $pursuit, ?EntityId $term = null, ?EntityId $load = null): array
    {
        $actor = $this->staff();
        return $this->transactions->run(function () use ($student, $pursuit, $actor, $term, $load): array {
            $this->students->lock($student);
            [$s, $p] = $this->scope($student, $pursuit);
            $this->current($s, $p);
            $period = EntityId::generate();
            $evidence = $this->proposals->calculate(
                $student,
                $pursuit,
                $period,
                new HistoryReadBudget(maximumBytes: 4_194_304, maximumMilliseconds: 5000),
                $term,
                $load
            );
            $proof = new \Domain\Student\ValueObject\StandingProposalEvidence($evidence);
            $revision = \Domain\Student\ValueObject\StandingProposalRules::hash($evidence);
            $gpa = new \Domain\DegreeAudit\ValueObject\GpaTotals(
                $evidence['quality_points_milli'],
                $evidence['gpa_credits_milli']
            );
            $this->staff($actor);
            return ['student_id' => $student->value, 'pursuit_id' => $pursuit->value,
                'standing' => $proof->band(), 'scope' => $proof->scopeSummary(),
                'assessment' => $proof->assessmentSummary(), ...$this->proposals->loadSummary($proof),
                'gpa_milli' => $gpa->milli(),
                'gpa_credits_milli' => $gpa->creditsMilli, 'as_of' => $evidence['as_of'],
                'policy_publication_id' => $evidence['policy_publication_id'],
                'policy_version' => $evidence['policy_version'],
                'proposal' => [...$term === null ? [] : ['term_id' => $term->value],
                    ...$load === null ? [] : ['load_id' => $load->value],
                    'period_id' => $period->value, 'revision' => $revision,
                    'token' => $this->proofs->issue(
                        'standing-proposal',
                        'registrar',
                        $pursuit,
                        $actor,
                        $period,
                        $revision
                    )]];
        });
    }

    public function proposalTerms(
        EntityId $student,
        EntityId $pursuit,
        string $search = '',
        ?EntityId $after = null
    ): array {
        $actor = $this->staff();
        if (
            !mb_check_encoding($search, 'UTF-8') || mb_strlen($search) > 80
            || preg_match('/[\x00-\x1F\x7F]/', $search)
        ) {
            throw new ValidationException([['field' => 'search',
                'message' => \Codefy\Framework\Helpers\trans_html('Use a search of up to eighty characters.')]]);
        }
        [$s, $p] = $this->scope($student, $pursuit);
        $this->current($s, $p);
        $rows = $this->proposalTerms->page(trim($search), $after);
        $this->staff($actor);
        return [
            'student_id' => $student->value,
            'pursuit_id' => $pursuit->value,
            'after' => $after?->value,
            'search' => trim($search),
            'items' => array_slice($rows, 0, 20),
            'next_after' => count($rows) > 20 ? $rows[19]['id'] : null,
        ];
    }

    private function proposalEvidence(
        EntityId $student,
        EntityId $pursuit,
        StandingPeriods $next,
        array $before,
        #[\SensitiveParameter] ?array $proposal,
        HistoryReadBudget $budget,
    ): ?array {
        if ($proposal === null) {
            return null;
        }
        if (
            !in_array(count($proposal), [3, 4, 5], true)
            || array_diff(array_keys($proposal), ['period_id', 'revision', 'token', 'term_id', 'load_id']) !== []
            || (array_key_exists('term_id', $proposal) && !is_string($proposal['term_id']))
            || (array_key_exists('load_id', $proposal) && !is_string($proposal['load_id']))
            || !is_string($proposal['period_id'] ?? null) || !is_string($proposal['revision'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $proposal['revision']) !== 1 || !is_string($proposal['token'] ?? null)
        ) {
            throw new ValidationException([['field' => 'proposal',
                'message' => \Codefy\Framework\Helpers\trans_html(
                    'Calculate a fresh standing proposal before reviewing.'
                )]]);
        }
        [$s, $p] = $this->scope($student, $pursuit);
        $this->current($s, $p);
        if (in_array($proposal['period_id'], array_column($before, 'id'), true)) {
            throw new ValidationException([['field' => 'proposal', 'message' => \Codefy\Framework\Helpers\trans_html(
                'A current GPA proposal must be recorded as a new standing period.'
            )]]);
        }
        $period = new EntityId($proposal['period_id']);
        $evidence = $this->proposals->calculate(
            $student,
            $pursuit,
            $period,
            $budget,
            isset($proposal['term_id']) ? new EntityId($proposal['term_id']) : null,
            isset($proposal['load_id']) ? new EntityId($proposal['load_id']) : null
        );
        if (!hash_equals($proposal['revision'], \Domain\Student\ValueObject\StandingProposalRules::hash($evidence))) {
            throw new ConcurrentModificationException(\Codefy\Framework\Helpers\trans_html(
                'The standing proposal source changed. Calculate and review it again.'
            ));
        }
        new \Domain\Student\ValueObject\StandingProposalEvidence($evidence)->routing(
            $student->value,
            $pursuit->value,
            $next->rows
        );
        $this->proofs->validate(
            $proposal['token'],
            'standing-proposal',
            'registrar',
            $pursuit,
            $this->staff(),
            $period,
            $proposal['revision']
        );
        return $evidence;
    }

    /** Minimal owner/advisor presentation; staff narratives and policy references stay private. */
    public function read(
        EntityId $student,
        EntityId $pursuit,
        bool $advisor = false,
        ?int $expectedVersion = null,
        ?EntityId $expectedOperation = null,
        ?string $expectedNoticeStatus = null,
    ): array {
        $actor = $this->reader($student, $pursuit, $advisor);
        if ($advisor) {
            return $this->transactions->run(function () use (
                $student,
                $pursuit,
                $expectedVersion,
                $expectedOperation,
                $expectedNoticeStatus,
                $actor,
            ): array {
                $this->audit->record($actor, "advising.standing_read", $student);
                if ($this->reader($student, $pursuit, true)->value !== $actor->value) {
                    throw new AccessDeniedException();
                }
                return $this->readStanding(
                    $student,
                    $pursuit,
                    true,
                    $actor,
                    $expectedVersion,
                    $expectedOperation,
                    $expectedNoticeStatus,
                );
            });
        }
        return $this->readStanding(
            $student,
            $pursuit,
            false,
            $actor,
            $expectedVersion,
            $expectedOperation,
            $expectedNoticeStatus,
        );
    }

    private function readStanding(
        EntityId $student,
        EntityId $pursuit,
        bool $advisor,
        EntityId $actor,
        ?int $expectedVersion,
        ?EntityId $expectedOperation,
        ?string $expectedNoticeStatus,
    ): array {
        [, $p] = $this->scope($student, $pursuit);
        $this->programs->verify($p);
        $latest = $this->ledger->latest($student, $pursuit);
        if (($expectedVersion === null) !== ($expectedOperation === null)) {
            throw new \InvalidArgumentException(\Codefy\Framework\Helpers\trans_html(
                'Use the complete standing notification reference.'
            ));
        }
        if (
            $expectedVersion !== null
            && ($latest?->event->playhead() !== $expectedVersion
            || ($latest?->event->payload()['operation_id'] ?? null) !== $expectedOperation->value)
        ) {
            throw new ConcurrentModificationException(\Codefy\Framework\Helpers\trans_html(
                'The standing changed. Reopen the notification.'
            ));
        }
        if ($expectedOperation !== null && $this->history->verifyOperation($expectedOperation) !== 1) {
            throw new CorruptHistoryException();
        }
        $noticeStatus = $latest?->event instanceof StudentStandingWasCorrected ? 'corrected' : 'recorded';
        if ($expectedNoticeStatus !== null && ($latest === null || $noticeStatus !== $expectedNoticeStatus)) {
            throw new ConcurrentModificationException(trans('The standing changed. Reopen the notification.'));
        }
        $rows = $latest === null ? [] : new StandingPeriods($latest->event->payload()["rows"])->rows;
        $program = $this->students->program($p->programId);
        $result = [
            "student_id" => $student->value,
            "pursuit_id" => $pursuit->value,
            "program_code" => $program["code"],
            "program_title" => $program["title"],
            "items" => array_map(
                static fn(array $row): array => array_intersect_key(
                    $row,
                    array_flip(["code", "title", "starts_on", "ends_on"]),
                ),
                $rows,
            ),
            "pursuit_status" => $p->status,
            "as_of" => $this->clock->now()->format("Y-m-d"),
        ];
        if ($actor->value !== $this->reader($student, $pursuit, $advisor)->value) {
            throw new AccessDeniedException();
        }
        return $result;
    }

    public function ownerDecision(EntityId $student, EntityId $pursuit, EntityId $reference): array
    {
        $actor = $this->reader($student, $pursuit, false);
        return $this->transactions->run(function () use ($student, $pursuit, $reference, $actor): array {
            $this->students->lock($student);
            if ($this->reader($student, $pursuit, false)->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            [, $assignment] = $this->scope($student, $pursuit);
            $this->programs->verify($assignment);
            $budget = new HistoryReadBudget(maximumBytes: 4_194_304, maximumMilliseconds: 5000);
            $root = $this->ledger->load($student, $pursuit, $budget, $reference);
            $decision = $root->selectedDecision($reference)
                ?? throw new RecordNotFoundException(trans('Saved standing decision not found.'));
            $this->audit->record($actor, 'standing.owner_decision_read', $pursuit);
            if ($this->reader($student, $pursuit, false)->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            if ($this->history->verifyOperation($reference) !== 1) {
                throw new CorruptHistoryException();
            }
            $budget->checkTime();
            return [
                'student_id' => $student->value,
                'pursuit_id' => $pursuit->value,
                'operation_id' => $reference->value,
                ...$decision,
            ];
        });
    }

    public function timeline(EntityId $student, EntityId $pursuit, ?string $cursor = null): array
    {
        $actor = $this->staff();
        $this->authorize("sis:audit:read", $actor);
        return $this->transactions->run(function () use ($student, $pursuit, $cursor, $actor): array {
            $this->students->lock($student);
            $scope = $this->scope($student, $pursuit);
            $this->audit->record($actor, 'standing.history_read', $pursuit);
            $this->staff($actor);
            $this->authorize('sis:audit:read', $actor);
            if ($scope != $this->scope($student, $pursuit)) {
                throw new ConcurrentModificationException(\Codefy\Framework\Helpers\trans(
                    'Student standing context changed. Reload the history.'
                ));
            }
            $budget = new HistoryReadBudget(maximumBytes: 4_194_304, maximumMilliseconds: 5000);
            $page = $budget->page($this->history, $this->stream($pursuit), $cursor, 20);
            $items = [];
            foreach ($page->events as $stored) {
                StudentStanding::validate(
                    $data = $stored->event->payload(),
                    $stored->event instanceof StudentStandingWasCorrected,
                );
                if (
                    $data['student_id'] !== $student->value
                    || $data['pursuit_id'] !== $pursuit->value
                    || $stored->context->origin !== 'command'
                    || $stored->context->actor === null
                    || $stored->context->reason === null
                    || $stored->context->effectiveAt === null
                    || $stored->context->correlation?->value !== $data['operation_id']
                    || !($stored->event instanceof StudentStandingWasRecorded
                        || $stored->event instanceof StudentStandingWasCorrected)
                ) {
                    throw new CorruptHistoryException();
                }
                $items[] = [
                    "kind" =>
                        $stored->event instanceof StudentStandingWasCorrected
                            ? "historical_correction"
                            : "determination",
                    "version" => $stored->event->playhead(),
                    "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
                    "reason" => $stored->context->reason,
                    "rows" => $data["rows"],
                    ...($proof = StudentStanding::proposalEvidence($stored->event)) === null ? []
                        : ["proposal" => $this->proposals->summary($proof, $budget)],
                ];
            }
            if (array_any($items, static fn(array $item): bool => isset($item['proposal']['load']))) {
                try {
                    $this->authorize(LoadDeterminationService::PERMISSION, $actor);
                } catch (AccessDeniedException) {
                    foreach ($items as &$item) {
                        if (isset($item['proposal']['load'])) {
                            $item['proposal']['load'] = ['restricted' => true];
                        }
                    }
                    unset($item);
                }
            }
            $this->staff($actor);
            $this->authorize("sis:audit:read", $actor);
            $budget->checkTime();
            return [
                'student_id' => $student->value,
                'pursuit_id' => $pursuit->value,
                'cursor' => $cursor,
                'items' => $items,
                'next_cursor' => $page->nextCursor,
            ];
        });
    }

    /**
     * Lock every standing definition the new rows name, in identity order, before any definition read.
     *
     * @param list<array<string,mixed>> $rows
     */
    private function lockDefinitions(array $rows): void
    {
        $ids = array_unique(array_column($rows, "definition_id"));
        sort($ids, SORT_STRING);
        foreach ($ids as $id) {
            $this->records->lockDefinition(new EntityId($id));
        }
    }

    private function eligible(array $before, array $after): void
    {
        $old = array_column($before, null, "id");
        foreach ($after as $row) {
            $previous = $old[$row["id"]] ?? null;
            $sameLabel =
            $previous !== null &&
            array_intersect_key(
                $previous,
                array_flip(["definition_id", "code", "title", "policy_reference"]),
            ) ===
            array_intersect_key(
                $row,
                array_flip(["definition_id", "code", "title", "policy_reference"]),
            );
            $narrowed =
            $sameLabel &&
            $row["starts_on"] >= $previous["starts_on"] &&
            $row["ends_on"] !== null &&
            $row["ends_on"] <= ($previous["ends_on"] ?? "9999-12-31");
            if ($previous === $row || $narrowed) {
                continue;
            }
            $definition = $this->records->definition(new EntityId($row["definition_id"]));
            if (
                !$definition["active"] ||
                $definition["code"] !== $row["code"] ||
                $definition["title"] !== $row["title"]
            ) {
                throw new ValidationException([
                    [
                        "field" => "rows",
                        "message" =>
                            "A standing definition changed or was retired. " .
                            "Choose its current active definition before reviewing.",
                    ],
                ]);
            }
        }
    }

    private function scope(EntityId $student, EntityId $pursuit): array
    {
        $s = $this->admissions->student($student);
        $p = $this->students->assignment($pursuit);
        if ($p->studentId->value !== $student->value) {
            throw new RecordNotFoundException("Student program not found.");
        }
        return [$s, $p];
    }

    private function current(\Domain\Student\Student $student, \Domain\Student\StudentProgram $pursuit): void
    {
        $budget = new HistoryReadBudget();
        $this->programs->verify($pursuit, $budget);
        if ($pursuit->status !== "active") {
            throw new AccessDeniedException("New standing decisions require an active pursuit.");
        }
        $this->primary->verify($student, $budget);
        if (
            $pursuit->status !== "active" ||
            $this->primary->current($student)["assignment_id"] !== $pursuit->id->value
        ) {
            throw new AccessDeniedException(
                "New standing decisions require the current primary, active pursuit.",
            );
        }
    }

    private function writable(
        \Domain\Student\Student $student,
        \Domain\Student\StudentProgram $pursuit,
        bool $historicalEvidence,
    ): void {
        if ($pursuit->status !== "closed") {
            $this->current($student, $pursuit);
            if ($historicalEvidence) {
                throw new ValidationException([
                    [
                        "field" => "historical_evidence",
                        "message" => "Review the current active pursuit as a new determination.",
                    ],
                ]);
            }
            return;
        }
        $this->authorize(self::CORRECT);
        $budget = new HistoryReadBudget();
        $this->programs->verify($pursuit, $budget);
        $this->primary->documentContext($student, $budget);
        if (!$historicalEvidence) {
            throw new ValidationException([
                [
                    "field" => "historical_evidence",
                    "message" => "Confirm institutional evidence for this historical correction.",
                ],
            ]);
        }
    }

    /**
     * Why the signed-in reviewer cannot record a changed standing for this pursuit, or null when they can. It runs
     * the same program checks as reviseForCorrectionReview, so the review screen and the server cannot disagree.
     */
    public function correctionChangeBlock(EntityId $student, EntityId $pursuit): ?string
    {
        [$s, $p] = $this->scope($student, $pursuit);
        try {
            $this->writable($s, $p, $p->status === 'closed');
            return null;
        } catch (AccessDeniedException) {
            return $p->status === 'closed' ? 'closed_program_needs_correct_permission' : 'not_primary_program';
        }
    }

    private function canEdit(\Domain\Student\Student $student, \Domain\Student\StudentProgram $pursuit): bool
    {
        try {
            $this->writable($student, $pursuit, $pursuit->status === "closed");
            return true;
        } catch (AccessDeniedException) {
            return false;
        }
    }

    private function revision(
        \Domain\Student\Student $s,
        \Domain\Student\StudentProgram $p,
        StudentStanding $root,
    ): string {
        $budget = new HistoryReadBudget();
        return hash(
            "sha256",
            json_encode(
                [
                    $s->id->value,
                    $s->personId->value,
                    $s->programId->value,
                    $p->id->value,
                    $p->status,
                    $this->programs->verify($p, $budget),
                    $this->primary->documentContext($s, $budget),
                    $root->playhead(),
                    $root->rows(),
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
    }

    private function unchanged(
        string $revision,
        \Domain\Student\Student $s,
        \Domain\Student\StudentProgram $p,
        StudentStanding $root,
    ): void {
        if (!hash_equals($this->revision($s, $p, $root), $revision)) {
            throw new ConcurrentModificationException(
                "The pursuit or standing changed. Reload and review again.",
            );
        }
    }

    private function reader(EntityId $student, EntityId $pursuit, bool $advisor): EntityId
    {
        if ($advisor) {
            return $this->advisors->requireAdvisor($student, $pursuit);
        }
        $actor = $this->access->authenticatedUserId();
        $person = $this->admissions->person($this->admissions->student($student)->personId);
        if ($person->ownerUserId?->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function staff(?EntityId $expected = null): EntityId
    {
        $actor = $this->authorize(self::MANAGE, $expected);
        $this->authorize("sis:student:read", $actor);
        return $actor;
    }

    private function authorize(string $permission, ?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission($permission);
        if (
            $actor->value !== $this->access->authenticatedUserId()->value ||
            ($expected !== null && $expected->value !== $actor->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function validateRows(#[\SensitiveParameter] array $rows): StandingPeriods
    {
        try {
            return new StandingPeriods($rows);
        } catch (\InvalidArgumentException $invalid) {
            throw new ValidationException([["field" => "rows", "message" => $invalid->getMessage()]]);
        }
    }

    private function reason(#[\SensitiveParameter] string $reason): void
    {
        if (
            !mb_check_encoding($reason, "UTF-8") ||
            trim($reason) === "" ||
            mb_strlen($reason) > 10000 ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason)
        ) {
            throw new ValidationException([
                ["field" => "reason", "message" => "Enter a reason for the standing decision."],
            ]);
        }
    }

    private function stream(EntityId $pursuit): StreamReference
    {
        return new StreamReference(new StudentStandingId($pursuit->value), "student_standing");
    }

    private function intent(
        EntityId $student,
        EntityId $pursuit,
        StandingPeriods $next,
        string $revision,
        #[\SensitiveParameter] string $reason,
        bool $historicalEvidence,
        #[\SensitiveParameter] ?array $proposal = null,
    ): string {
        return hash(
            "sha256",
            json_encode(
                [
                    $student->value,
                    $pursuit->value,
                    $revision,
                    $next->rows,
                    $reason,
                    ...$historicalEvidence ? ["historical_evidence_confirmed"] : [],
                    ...$proposal === null ? [] : [\Domain\Student\ValueObject\StandingProposalRules::hash($proposal)],
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
    }
}
