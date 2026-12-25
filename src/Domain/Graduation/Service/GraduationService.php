<?php

declare(strict_types=1);

namespace Domain\Graduation\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\DegreeAudit\Service\DegreeProgressService;
use Domain\DegreeAudit\Service\RecordedProgressReader;
use Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot;
use Domain\DegreeAudit\ValueObject\SavedAuditExplanations;
use Domain\Graduation\Event\GraduationDecisionWasRecorded;
use Domain\Graduation\Event\GraduationGroupWasRecorded;
use Domain\Graduation\GraduationGroup;
use Domain\Graduation\Repository\GraduationRepository;
use Domain\Graduation\ValueObject\GraduationGroupId;
use Domain\Graduation\ValueObject\GraduationId;
use Domain\Graduation\ValueObject\GraduationSchema;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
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
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Service\StudentProgramStatusLedger;
use Domain\Student\Service\StudentSpecializationService;

use function Codefy\Framework\Helpers\trans;

final readonly class GraduationService
{
    public const string REVIEW = "sis:graduation:review";
    public const string CONFER = "sis:graduation:confer";
    private const int HISTORY_LIMIT = 2000;
    private const int HISTORY_PAGE_SIZE = 10;

    public function __construct(
        private GraduationReader $reader,
        private GraduationRepository $records,
        private HistoricalEventStore $history,
        private DegreeProgressService $progress,
        private StudentRecordRepository $students,
        private StudentProgramStatusLedger $statuses,
        private StudentSpecializationService $curriculum,
        private AdmissionsRepository $admissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private ReviewProof $proofs,
        private Clock $clock,
        private \Domain\Person\Service\ProfileLedger $profiles,
        private \Domain\Person\Repository\PersonProfileRepository $people,
        private GraduationNotifications $notifications,
        private RecordedProgressReader $recordedProgress,
    ) {
    }

    public function current(
        EntityId $student,
        EntityId $pursuit,
        string $channel,
        ?HistoryReadBudget $budget = null,
    ): array {
        $actor = $this->authorize($student, $pursuit, $channel);
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $channel,
            $actor,
            $budget,
        ): array {
            $this->students->lock($student);
            $budget ??= new HistoryReadBudget();
            $personId = $this->admissions->student($student)->personId;
            $this->people->lock($personId);
            $person = $this->admissions->person($personId);
            $this->profiles->coreReference($person, $budget);
            $root = $this->reader->load($student, $pursuit, $budget);
            $state = $root->state();
            $eligibility = $state["eligibility"];
            $assignment = $this->students->assignment($pursuit);
            $program = $this->students->program($assignment->programId);
            $result = [
                'student_id' => $student->value,
                'pursuit_id' => $pursuit->value,
                'channel' => $channel,
                'pursuit_program' => ['code' => $program['code'], 'title' => $program['title']],
                "identity" => ['name' => trim($person->givenName . ' ' . $person->familyName),
                    'institutional_id' => $person->institutionalId->value],
                "version" => $root->playhead(),
                "credential" => $state["credential"],
                "ever_awarded" => $state["ever_awarded"],
                "eligibility" =>
                    $eligibility === null
                        ? null
                        : [
                            "eligible" => $eligibility["eligible"],
                            "proposal" => $eligibility["proposal"],
                            "as_of_date" =>
                                $eligibility["snapshot"]["as_of_date"],
                        ],
                "can_review" =>
                    $channel === "staff" &&
                    $assignment->status ===
                        "active" &&
                    $state["credential"] === null &&
                    $this->can(self::REVIEW),
                "can_confer" =>
                    $channel === "staff" && $this->can(self::CONFER),
            ];
            $this->authorize($student, $pursuit, $channel, $actor);
            return $result;
        });
    }

    public function timeline(
        EntityId $student,
        EntityId $pursuit,
        string $channel,
        ?string $cursor = null,
    ): array {
        $actor = $this->authorize($student, $pursuit, $channel);
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $channel,
            $cursor,
            $actor,
        ): array {
            $this->students->lock($student);
            $canViewEvaluation = $channel === 'owner' || $this->can(self::REVIEW) || $this->can(self::CONFER);
            $this->audit->record($actor, "graduation.history_read", $pursuit);
            if ($canViewEvaluation) {
                $this->authorizeEvaluation($student, $pursuit, $channel, $actor);
            } else {
                $this->authorize($student, $pursuit, $channel, $actor);
            }
            $budget = new HistoryReadBudget(maximumEvents: self::HISTORY_LIMIT + self::HISTORY_PAGE_SIZE);
            $root = $this->reader->load($student, $pursuit, $budget);
            if ($root->playhead() > self::HISTORY_LIMIT) {
                throw new HistoryReadLimitException();
            }
            $page = $budget->page(
                $this->history,
                GraduationReader::stream($pursuit),
                $cursor,
                self::HISTORY_PAGE_SIZE,
            );
            if ($page->throughVersion > $root->playhead()) {
                throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
            }
            $items = [];
            foreach ($page->events as $stored) {
                $p = $stored->event->payload();
                $version = $stored->event->playhead();
                $evaluation = $canViewEvaluation ? match ($p['action']) {
                    'eligibility' => $version,
                    'confer', 'correct', 'revoke' => $root->credentialEvaluationVersion($p['decision_id']),
                } : null;
                $items[] = [
                    'position' => $version,
                    "action" => $p["action"],
                    "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
                    "credential" => $p["details"]["credential"] ?? null,
                    "eligible" => $p["details"]["eligible"] ?? null,
                    'evaluation_version' => $evaluation,
                ];
            }
            if ($canViewEvaluation) {
                $this->authorizeEvaluation($student, $pursuit, $channel, $actor);
            } else {
                $this->authorize($student, $pursuit, $channel, $actor);
            }
            return [
                'student_id' => $student->value,
                'pursuit_id' => $pursuit->value,
                'channel' => $channel,
                'cursor' => $cursor,
                'current_version' => $root->playhead(),
                'through_version' => $page->throughVersion,
                'items' => $items,
                'next_cursor' => $page->nextCursor,
            ];
        });
    }

    /** Curated original result only; no current-coursework calculation or raw frozen inputs. */
    public function evaluation(EntityId $student, EntityId $pursuit, int $version, string $channel): array
    {
        return $this->readRetainedDecision($student, $pursuit, $version, $channel);
    }

    public function evaluationReceipt(EntityId $student, EntityId $pursuit, EntityId $reference): array
    {
        return $this->readRetainedDecision($student, $pursuit, $reference, 'staff');
    }

    public function verifyEvaluation(EntityId $student, EntityId $pursuit, int $version): array
    {
        return $this->readRetainedDecision($student, $pursuit, $version, 'staff', verifyEvaluation: true);
    }

    public function credentialDecisionReceipt(
        EntityId $student,
        EntityId $pursuit,
        EntityId $reference,
        bool $compare = false,
    ): array {
        return $this->readRetainedDecision(
            $student,
            $pursuit,
            $reference,
            'staff',
            credentialReceipt: true,
            compareCredential: $compare,
        );
    }

    private function readRetainedDecision(
        EntityId $student,
        EntityId $pursuit,
        int|EntityId $selector,
        string $channel,
        bool $credentialReceipt = false,
        bool $verifyEvaluation = false,
        bool $compareCredential = false,
    ): array {
        $authorize = fn (?EntityId $expected): EntityId => $credentialReceipt
            ? $this->authorize($student, $pursuit, 'confer', $expected)
            : $this->authorizeEvaluation($student, $pursuit, $channel, $expected);
        $actor = $authorize(null);
        if (is_int($selector) && ($selector < 1 || $selector > 2000)) {
            throw new ValidationException([
                ['field' => 'version', 'message' => trans('Choose a recorded eligibility version.')],
            ]);
        }
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $selector,
            $channel,
            $actor,
            $authorize,
            $credentialReceipt,
            $verifyEvaluation,
            $compareCredential,
        ): array {
            $this->students->lock($student);
            $budget = new HistoryReadBudget(maximumBytes: 4_194_304, maximumMilliseconds: 5000);
            $personId = $this->admissions->student($student)->personId;
            $this->people->lock($personId);
            $person = $this->admissions->person($personId);
            $this->profiles->coreReference($person, $budget);
            $authorize($actor);
            $root = $this->reader->load($student, $pursuit, $budget, $selector);
            $retained = $root->selectedDecision();
            $actions = $credentialReceipt ? ['confer', 'correct', 'revoke'] : ['eligibility'];
            if (
                !in_array($retained['action'] ?? null, $actions, true) ||
                $selector instanceof EntityId && ($root->receipt($selector->value)['actor'] ?? null) !== $actor->value
            ) {
                throw new RecordNotFoundException($credentialReceipt
                    ? trans('Recorded credential decision not found.')
                    : trans('Recorded eligibility not found.'));
            }
            $details = $retained['details'];
            $result = ['student_id' => $student->value, 'pursuit_id' => $pursuit->value, 'channel' => $channel,
                'version' => $retained['version'], 'recorded_at' => $retained['recorded_at']];
            if ($credentialReceipt) {
                $result += [
                    'operation_id' => $retained['operation_id'],
                    'action' => $retained['action'],
                    'credential' => $details['credential'] ?? null,
                ];
            } elseif (!$verifyEvaluation) {
                $result += [
                    'eligible' => $details['eligible'], 'proposal' => $details['proposal'],
                    'summary' => new DegreeProgressSnapshot($details['snapshot'])->summary() + [
                        'explanations' => SavedAuditExplanations::view($details['explanations'] ?? null),
                    ],
                ];
                if ($selector instanceof EntityId) {
                    $result['evaluation_reference'] = $selector->value;
                }
                if ($channel === 'staff') {
                    $result['institutional_review'] = ['attested' => $details['attested'],
                        'history_acknowledged' => $details['history_acknowledged']];
                    if (isset($details['progress_reference'])) {
                        $result['progress_reference'] = $details['progress_reference'];
                    }
                }
            }
            $this->audit->record(
                $actor,
                match (true) {
                    $credentialReceipt => 'graduation.credential_decision_receipt_read',
                    $verifyEvaluation => 'graduation.evaluation_verification_checked',
                    default => 'graduation.evaluation_read',
                },
                $pursuit,
            );
            $authorize($actor);
            if ($this->admissions->student($student)->personId->value !== $personId->value) {
                throw new ConcurrentModificationException(
                    trans('Graduation history changed. Open the recorded decision again.'),
                );
            }
            $this->profiles->coreReference($this->admissions->person($personId), $budget);
            $current = $this->reader->load($student, $pursuit, $budget);
            if (
                $current->playhead() !== $root->playhead() ||
                !hash_equals(GraduationSchema::hash($root->state()), GraduationSchema::hash($current->state()))
            ) {
                throw new ConcurrentModificationException(
                    trans('Graduation history changed. Open the recorded decision again.'),
                );
            }
            if ($this->history->verifyOperation(new EntityId($retained['operation_id'])) !== 1) {
                throw new CorruptHistoryException();
            }
            if ($verifyEvaluation) {
                $snapshot = new DegreeProgressSnapshot($details['snapshot']);
                if (isset($details['progress_reference'])) {
                    $this->verifyProgressReference($details['progress_reference'], $snapshot, $budget);
                }
                $result['verified'] = $this->progress->verifySnapshot($snapshot);
            }
            $authorize($actor);
            $budget->checkTime();
            if ($compareCredential) {
                $state = $current->state();
                if (!$state['ever_awarded']) {
                    throw new CorruptHistoryException();
                }
                $result['current'] = [
                    'student_id' => $student->value,
                    'pursuit_id' => $pursuit->value,
                    'channel' => 'staff',
                    'version' => $current->playhead(),
                    'credential' => $state['credential'],
                ];
            }
            return $result;
        });
    }

    private function authorizeEvaluation(
        EntityId $student,
        EntityId $pursuit,
        string $channel,
        ?EntityId $expected,
    ): EntityId {
        if (!in_array($channel, ['staff', 'owner'], true)) {
            throw new AccessDeniedException();
        }
        $actor = $this->authorize($student, $pursuit, $channel, $expected);
        if ($channel === 'staff') {
            try {
                $permitted = $this->access->requirePermission(self::REVIEW);
            } catch (AccessDeniedException) {
                $permitted = $this->access->requirePermission(self::CONFER);
            }
            if ($permitted->value !== $actor->value) {
                throw new AccessDeniedException();
            }
        }
        return $actor;
    }

    public function review(
        EntityId $student,
        EntityId $pursuit,
        string $action,
        array $request,
        #[\SensitiveParameter] string $reason,
    ): array {
        $actor = $this->authorize($student, $pursuit, $action);
        $this->reason($reason);
        $this->request($action, $request);
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $action,
            $request,
            $reason,
            $actor,
        ): array {
            $this->students->lock($student);
            $operation = EntityId::generate();
            $context = $this->context(
                $student,
                $pursuit,
                $operation,
                $action,
                $request,
                new HistoryReadBudget(),
            );
            $revision = GraduationSchema::hash($context);
            $intent = $this->intent(
                $student,
                $pursuit,
                $action,
                $request,
                $revision,
                $reason,
            );
            $this->authorize($student, $pursuit, $action, $actor);
            $details = $context["details"];
            return [
                "student_id" => $student->value,
                "pursuit_id" => $pursuit->value,
                "operation_id" => $operation->value,
                "action" => $action,
                "request" => $request,
                "revision" => $revision,
                "reason" => trim($reason),
                "summary" => [
                    "identity" => $context["identity_label"],
                    "eligible" => $details["eligible"] ?? null,
                    "proposal" =>
                        $details["proposal"] ??
                        ($details["credential"]["proposal"] ??
                            ($context["current_credential"]["proposal"] ??
                                null)),
                    "term" => isset($details["proposal"])
                        ? $this->students->term(
                            new EntityId($details["proposal"]["term_id"]),
                        )
                        : $details["credential"]["term"] ??
                            ($context["current_credential"]["term"] ?? null),
                    "progress" => isset($details["snapshot"])
                        ? new DegreeProgressSnapshot(
                            $details["snapshot"],
                        )->summary() + [
                            "explanations" => SavedAuditExplanations::view($details["explanations"] ?? null),
                        ]
                        : null,
                    "closes_pursuit" => $action === "confer",
                ],
                "review_token" => $this->proofs->issue(
                    "graduation",
                    $action,
                    $pursuit,
                    $actor,
                    $operation,
                    $intent,
                ),
            ];
        });
    }

    public function confirm(
        EntityId $student,
        EntityId $pursuit,
        EntityId $operation,
        string $action,
        array $request,
        string $revision,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->recordReviewed(
            $student,
            $pursuit,
            $operation,
            $action,
            $request,
            $revision,
            $reason,
            $token,
            new HistoryReadBudget(),
            true,
        )["result"];
    }

    /** The result of a recorded decision, read back under the decision's own checks; records nothing. */
    public function confirmed(
        EntityId $student,
        EntityId $pursuit,
        EntityId $operation,
        string $action,
        array $request,
        string $revision,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->recordReviewed(
            $student,
            $pursuit,
            $operation,
            $action,
            $request,
            $revision,
            $reason,
            $token,
            new HistoryReadBudget(),
            true,
            true,
        )["result"];
    }

    /** Internal completion evidence stays within the transaction; it is never a customer response. */
    private function recordReviewed(
        EntityId $student,
        EntityId $pursuit,
        EntityId $operation,
        string $action,
        array $request,
        string $revision,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $token,
        HistoryReadBudget $budget,
        bool $verifyImmediately,
        bool $replay = false,
    ): array {
        $actor = $this->authorize($student, $pursuit, $action);
        $this->reason($reason);
        $this->request($action, $request);
        $intent = $this->intent(
            $student,
            $pursuit,
            $action,
            $request,
            $revision,
            $reason,
        );
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $operation,
            $action,
            $request,
            $revision,
            $reason,
            $token,
            $actor,
            $intent,
            $budget,
            $verifyImmediately,
            $replay,
        ): array {
            $this->students->lock($student);
            $root = $this->reader->load($student, $pursuit, $budget);
            $receipt = $root->receipt($operation->value);
            if ($replay && $receipt === null) {
                throw new RecordNotFoundException(trans('This graduation decision was not recorded.'));
            }
            $this->proofs->validate(
                $token,
                "graduation",
                $action,
                $pursuit,
                $actor,
                $operation,
                $intent,
                $receipt !== null,
            );
            if ($receipt !== null) {
                if (
                    $receipt["actor"] !== $actor->value ||
                    $receipt["intent"] !== $intent ||
                    $receipt["action"] !== $action
                ) {
                    throw new AccessDeniedException();
                }
                if ($this->history->verifyOperation($operation) !== 1) {
                    throw new CorruptHistoryException();
                }
                return ["result" => [
                    "status" => "recorded",
                    "operation_id" => $operation->value,
                    "action" => $action,
                ], "check" => null];
            }
            $context = $this->context(
                $student,
                $pursuit,
                $operation,
                $action,
                $request,
                $budget,
            );
            $this->same($revision, GraduationSchema::hash($context));
            $this->audit->record($actor, "graduation." . $action, $pursuit);
            $this->authorize($student, $pursuit, $action, $actor);
            $this->proofs->validate(
                $token,
                "graduation",
                $action,
                $pursuit,
                $actor,
                $operation,
                $intent,
            );
            $this->same(
                $revision,
                GraduationSchema::hash(
                    $this->context(
                        $student,
                        $pursuit,
                        $operation,
                        $action,
                        $request,
                        $budget,
                    ),
                ),
            );
            // All academic writers share this lock. Only the reviewed closure may change these facts.
            $state = $root->state();
            $at = $this->clock->now();
            $program = $context["program"];
            if ($action === "confer") {
                $closure = $this->statuses->change(
                    $this->students->assignment($pursuit),
                    "closed",
                    PublishedGradeId::forVersion(
                        $operation,
                        "graduation.close",
                    ),
                    $actor,
                    trim($reason),
                    correlation: $operation,
                );
                $program["status"] = "closed";
                $program["stream_version"] = $closure["version"];
            }
            $payload = [
                "decision_id" => $operation->value,
                "previous_decision_id" => $state["decision_id"],
                "student_id" => $student->value,
                "identity" => $context["identity"],
                "action" => $action,
                "details" => $context["details"],
                "revision" => $revision,
                "intent" => $intent,
            ];
            $event = GraduationDecisionWasRecorded::occur(
                new GraduationId($pursuit->value),
                $payload,
                ["__aggregate_type" => "graduation"],
            )->withPlayhead($root->playhead() + 1);
            $this->history->append(
                GraduationReader::stream($pursuit),
                $operation,
                $root->playhead(),
                new EventContext(
                    $actor,
                    $at,
                    $operation,
                    $state["decision_id"] === null
                        ? null
                        : new EntityId($state["decision_id"]),
                    trim($reason),
                ),
                [$event],
            );
            $stored = $this->history->latest(
                GraduationReader::stream($pursuit),
            );
            if (
                $stored === null ||
                $stored->event->payload()["decision_id"] !== $operation->value
            ) {
                throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
            }
            $root->accept($stored);
            $acceptedState = $root->state();
            $this->records->save($root, $state["version"]);
            $notification = $this->notifications->record(
                $this->admissions->student($student),
                $this->students->assignment($pursuit),
                $operation,
                $root->playhead(),
                $action,
            );
            $check = [
                "notification" => $notification,
                "student" => $student,
                "pursuit" => $pursuit,
                "actor" => $actor,
                "action" => $action,
                "identity" => $context["identity"],
                "identity_label" => $context["identity_label"],
                "program" => $program,
                "state" => $acceptedState,
                "snapshot" => match ($action) {
                    "eligibility" => $context["details"]["snapshot"],
                    "confer" => $state["eligibility"]["snapshot"],
                    default => null,
                },
                "progress_reference" => match ($action) {
                    "eligibility" => $context["details"]["progress_reference"] ?? null,
                    "confer" => $state["eligibility"]["progress_reference"] ?? null,
                    default => null,
                },
            ];
            if ($verifyImmediately) {
                $this->verifyCompletion($check, $budget);
            }
            return ["result" => [
                "status" => "recorded",
                "operation_id" => $operation->value,
                "action" => $action,
            ], "check" => $check];
        });
    }

    public function reviewGroup(
        array $candidates,
        #[\SensitiveParameter] string $reason,
    ): array {
        $this->access->requirePermission(self::CONFER);
        $this->reason($reason);
        if (
            !array_is_list($candidates) ||
            count($candidates) < 1 ||
            count($candidates) > 10
        ) {
            self::invalid("Choose between one and ten candidates.");
        }
        $selected = $locks = [];
        foreach ($candidates as $candidate) {
            if (!is_array($candidate)) {
                self::invalid("Choose valid graduation candidates.");
            }
            if (
                count($candidate) !== 2 ||
                array_diff(array_keys($candidate), [
                    "student_id",
                    "pursuit_id",
                ]) !== [] ||
                !is_string($candidate["student_id"]) ||
                !is_string($candidate["pursuit_id"])
            ) {
                self::invalid("Choose valid graduation candidates.");
            }
            $student = new EntityId($candidate["student_id"]);
            $pursuit = new EntityId($candidate["pursuit_id"]);
            if (isset($selected[$pursuit->value])) {
                self::invalid("Choose each pursuit once.");
            }
            $selected[$pursuit->value] = [$student, $pursuit];
            $locks[$student->value] = $student;
        }
        ksort($locks, SORT_STRING);
        return $this->transactions->run(function () use (
            $locks,
            $selected,
            $reason,
        ): array {
            foreach ($locks as $student) {
                $this->students->lock($student);
            }
            $reviews = [];
            foreach ($selected as [$student, $pursuit]) {
                $reviews[] = $this->review(
                    $student,
                    $pursuit,
                    "confer",
                    [],
                    $reason,
                );
            }
            return [
                'group_id' => GraduationGroup::reference(GraduationGroup::members($reviews))->value,
                'reviews' => $reviews,
            ];
        });
    }

    /** One bounded, atomic ceremony selection; every entry retains its own review, authority and receipt. */
    public function confirmGroup(array $reviews): array
    {
        return $this->confirmingGroup($reviews, false);
    }

    /** The result of a recorded ceremony group, read back under the group's own checks; records nothing. */
    public function confirmedGroup(array $reviews): array
    {
        return $this->confirmingGroup($reviews, true);
    }

    private function confirmingGroup(array $reviews, bool $replay): array
    {
        $actor = $this->access->requirePermission(self::CONFER);
        if (
            !array_is_list($reviews) ||
            count($reviews) < 1 ||
            count($reviews) > 10
        ) {
            self::invalid("Choose between one and ten reviewed candidates.");
        }
        $selected = $locks = $operations = [];
        foreach ($reviews as $review) {
            if (
                !is_array($review) ||
                ($review["action"] ?? null) !== "confer"
            ) {
                self::invalid("Review each selected candidate for conferral.");
            }
            foreach (
                [
                    "student_id",
                    "pursuit_id",
                    "operation_id",
                    "revision",
                    "reason",
                    "review_token",
                ] as $key
            ) {
                if (!is_string($review[$key] ?? null)) {
                    self::invalid(
                        "Review each selected candidate for conferral.",
                    );
                }
            }
            if (($review["request"] ?? null) !== []) {
                self::invalid("Review each selected candidate for conferral.");
            }
            $pursuit = new EntityId($review["pursuit_id"]);
            $student = new EntityId($review["student_id"]);
            if (isset($selected[$pursuit->value])) {
                self::invalid("Choose each pursuit once.");
            }
            $operation = new EntityId($review["operation_id"]);
            if (isset($operations[$operation->value])) {
                self::invalid("Choose each conferral operation once.");
            }
            $operations[$operation->value] = true;
            $selected[$pursuit->value] = $review;
            $locks[$student->value] = $student;
        }
        ksort($locks, SORT_STRING);
        return $this->transactions->run(function () use (
            $locks,
            $selected,
            $actor,
            $replay,
        ): array {
            foreach ($locks as $student) {
                $this->students->lock($student);
            }
            $members = GraduationGroup::members($selected);
            $reference = GraduationGroup::reference($members);
            $stream = self::groupStream($reference);
            $prior = $this->retainedGroup($reference, $actor);
            if ($prior !== null && $prior !== $members) {
                throw new CorruptHistoryException();
            }
            if ($replay && $prior === null) {
                throw new RecordNotFoundException(trans('Saved group conferral not found.'));
            }
            $results = $checks = [];
            // One allowance caps repeated source replay across at most ten candidates.
            $budget = new HistoryReadBudget(maximumPages: 1000);
            foreach ($selected as $review) {
                $accepted = $this->recordReviewed(
                    new EntityId($review["student_id"]),
                    new EntityId($review["pursuit_id"]),
                    new EntityId($review["operation_id"]),
                    "confer",
                    $review["request"],
                    $review["revision"],
                    $review["reason"],
                    $review["review_token"],
                    $budget,
                    false,
                    $replay,
                );
                if (($accepted["check"] === null) !== ($prior !== null)) {
                    throw new ConcurrentModificationException(
                        trans('Review the current group again before confirming.'),
                    );
                }
                $results[] = $accepted["result"];
                if ($accepted["check"] !== null) {
                    $checks[] = $accepted["check"];
                }
            }
            foreach ($checks as $check) {
                $this->verifyCompletion($check, $budget);
            }
            if ($prior === null) {
                $event = GraduationGroupWasRecorded::occur(
                    $stream->aggregateId,
                    ['members' => $members],
                    ['__aggregate_type' => GraduationGroup::TYPE],
                )->withPlayhead(1);
                $this->history->append(
                    $stream,
                    $reference,
                    0,
                    new EventContext($actor, $this->clock->now(), $reference),
                    [$event],
                );
            }
            return ["group_id" => $reference->value, "items" => $results];
        });
    }

    public function groupReceipt(EntityId $reference): array
    {
        $actor = $this->access->requirePermission(self::CONFER);
        return $this->transactions->run(function () use ($reference, $actor): array {
            $members = $this->retainedGroup($reference, $actor);
            if ($members === null) {
                throw new RecordNotFoundException(trans('Saved group conferral not found.'));
            }
            $students = array_unique(array_column($members, 'student_id'));
            sort($students, SORT_STRING);
            foreach ($students as $student) {
                $this->students->lock(new EntityId($student));
            }
            $budget = new HistoryReadBudget(maximumPages: 1000);
            $items = [];
            foreach ($members as $member) {
                $student = new EntityId($member['student_id']);
                $pursuit = new EntityId($member['pursuit_id']);
                $operation = new EntityId($member['operation_id']);
                $this->authorize($student, $pursuit, 'confer', $actor);
                $root = $this->reader->load($student, $pursuit, $budget, $operation);
                $decision = $root->selectedDecision();
                if (
                    ($decision['action'] ?? null) !== 'confer' ||
                    ($root->receipt($operation->value)['actor'] ?? null) !== $actor->value
                ) {
                    throw new CorruptHistoryException();
                }
                $items[] = $member + ['credential' => $decision['details']['credential']];
            }
            $this->audit->record($actor, 'graduation.group_receipt_read', $reference);
            if ($this->retainedGroup($reference, $actor) !== $members) {
                throw new CorruptHistoryException();
            }
            foreach ($members as $member) {
                $this->authorize(
                    new EntityId($member['student_id']),
                    new EntityId($member['pursuit_id']),
                    'confer',
                    $actor,
                );
                if ($this->history->verifyOperation(new EntityId($member['operation_id'])) !== 1) {
                    throw new CorruptHistoryException();
                }
            }
            return ['group_id' => $reference->value, 'items' => $items];
        });
    }

    private static function groupStream(EntityId $reference): StreamReference
    {
        return new StreamReference(new GraduationGroupId($reference->value), GraduationGroup::TYPE);
    }

    private function retainedGroup(EntityId $reference, EntityId $actor): ?array
    {
        $stored = $this->history->latest(self::groupStream($reference));
        if ($stored === null) {
            return null;
        }
        if ($stored->context->actor?->value !== $actor->value) {
            throw new RecordNotFoundException(trans('Saved group conferral not found.'));
        }
        if (
            !$stored->event instanceof GraduationGroupWasRecorded ||
            $stored->event->playhead() !== 1 ||
            $stored->context->correlation?->value !== $reference->value ||
            $this->history->verifyOperation($reference) !== 1
        ) {
            throw new CorruptHistoryException();
        }
        return GraduationGroup::members($stored->event->payload()['members']);
    }

    public function queue(?EntityId $after = null): array
    {
        $actor = $this->access->requirePermission(self::CONFER);
        return $this->transactions->run(function () use (
            $after,
            $actor,
        ): array {
            $rows = $this->records->queue($after);
            $items = [];
            $budget = new HistoryReadBudget();
            foreach ($rows as $index => $row) {
                $student = new EntityId($row["student_id"]);
                $pursuit = new EntityId($row["id"]);
                $this->authorize($student, $pursuit, "confer", $actor);
                $state = $this->reader
                    ->load($student, $pursuit, $budget)
                    ->state();
                if (($state['eligibility']['eligible'] ?? false) !== true || $state['credential'] !== null) {
                    throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
                }
                $person = $this->admissions->person($this->admissions->student($student)->personId);
                $this->profiles->coreReference($person, $budget);
                $this->authorize($student, $pursuit, "confer", $actor);
                if ($index === 10) {
                    break;
                }
                $items[] = [
                    "student_id" => $student->value,
                    "pursuit_id" => $pursuit->value,
                    "student_number" => $person->institutionalId->value,
                    "name" => trim($person->givenName . ' ' . $person->familyName),
                    "proposal" => $state["eligibility"]["proposal"],
                ];
            }
            $this->access->requirePermission(self::CONFER);
            if ($this->access->authenticatedUserId()->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            return [
                'after' => $after?->value,
                "items" => $items,
                "next_after" => count($rows) > 10 ? $rows[9]["id"] : null,
            ];
        });
    }

    /** Recheck the accepted facts after all writes, including later candidates in a group. */
    private function verifyCompletion(array $check, HistoryReadBudget $budget): void
    {
        $student = $check["student"];
        $pursuit = $check["pursuit"];
        $this->authorize($student, $pursuit, $check["action"], $check["actor"]);
        $state = $this->reader->load($student, $pursuit, $budget)->state();
        $this->same(GraduationSchema::hash($check["state"]), GraduationSchema::hash($state));
        $person = $this->admissions->person($this->admissions->student($student)->personId);
        $identity = $this->profiles->coreReference($person, $budget);
        $program = $this->statuses->documentContext($this->students->assignment($pursuit), $budget);
        $this->same(
            GraduationSchema::hash([$check["identity"], $check["identity_label"], $check["program"]]),
            GraduationSchema::hash([
                $identity,
                [
                    "name" => trim($person->givenName . " " . $person->familyName),
                    "institutional_id" => $person->institutionalId->value,
                ],
                $program,
            ]),
        );
        if ($check["snapshot"] !== null) {
            $expected = new DegreeProgressSnapshot($check["snapshot"]);
            $actual = new DegreeProgressSnapshot($this->progress->capture(
                $student,
                $pursuit,
                $budget,
                $expected->data["as_of_date"],
            ));
            $this->same($expected->fingerprint(), $actual->fingerprint());
            if ($check["progress_reference"] !== null) {
                $this->verifyProgressReference($check["progress_reference"], $expected, $budget);
            }
        }
        if ($check["action"] === "confer") {
            $credential = $state["credential"];
            $this->same(GraduationSchema::hash($credential["term"]), GraduationSchema::hash(
                $this->students->term(new EntityId($credential["proposal"]["term_id"])),
            ));
        }
        $this->authorize($student, $pursuit, $check["action"], $check["actor"]);
        $this->notifications->verify($check["notification"]);
    }

    private function context(
        EntityId $student,
        EntityId $pursuit,
        EntityId $operation,
        string $action,
        array $request,
        HistoryReadBudget $budget,
    ): array {
        $personId = $this->admissions->student($student)->personId;
        $this->people->lock($personId);
        $person = $this->admissions->person($personId);
        $identity = $this->profiles->coreReference($person, $budget);
        $root = $this->reader->load($student, $pursuit, $budget);
        $state = $root->state();
        $assignment = $this->students->assignment($pursuit);
        $program = $this->statuses->documentContext($assignment, $budget);
        if (in_array($action, ["eligibility", "confer"], true)) {
            if (
                $assignment->status !== "active" ||
                $state["credential"] !== null
            ) {
                self::invalid(
                    "Choose an active pursuit without a current credential.",
                );
            }
            $proposal =
            $action === "eligibility"
            ? $request["proposal"]
            : $state["eligibility"]["proposal"] ?? null;
            if (
                $proposal === null ||
                $proposal["awarded_on"] > $this->clock->now()->format("Y-m-d")
            ) {
                self::invalid(
                    "Choose a graduation date on or before today and record eligibility first.",
                );
            }
            $snapshot = new DegreeProgressSnapshot(
                $this->progress->capture(
                    $student,
                    $pursuit,
                    $budget,
                    $proposal["awarded_on"],
                ),
            );
            foreach ($snapshot->data["inputs"] as $work) {
                if (
                    ($work["completed_milli"] > 0 ||
                        ($work["grade_recorded"] &&
                            $proposal["awarded_on"] <
                                $this->clock->now()->format("Y-m-d"))) &&
                    ($work["completed_on"] === null ||
                        $work["completed_on"] > $proposal["awarded_on"])
                ) {
                    self::invalid(
                        trans("Verify actual completion dates on all earned work before the graduation date."),
                    );
                }
            }
            $term = $this->students->term(new EntityId($proposal["term_id"]));
            if ($action === "eligibility") {
                $details = [
                    "proposal" => $proposal,
                    "snapshot" => $snapshot->data,
                    // The readable audit frozen with this evaluation; later reads never rebuild it.
                    "explanations" => SavedAuditExplanations::capture($snapshot),
                    "attested" => $request["attested"],
                    "history_acknowledged" => $request["history_acknowledged"],
                    "eligible" => GraduationSchema::eligible(
                        $snapshot,
                        $request["attested"],
                        $request["history_acknowledged"],
                    ),
                ];
                if (isset($request["progress_reference"])) {
                    $reference = $request["progress_reference"];
                    $this->verifyProgressReference($reference, $snapshot, $budget);
                    $details["progress_reference"] = $reference;
                }
            } else {
                $eligibility = $state["eligibility"];
                if (
                    !$eligibility["eligible"] ||
                    !hash_equals(
                        new DegreeProgressSnapshot(
                            $eligibility["snapshot"],
                        )->fingerprint(),
                        $snapshot->fingerprint(),
                    )
                ) {
                    self::invalid(
                        trans(
                            "Eligibility is incomplete or the inputs changed. Record a new eligibility decision.",
                        ),
                    );
                }
                if (isset($eligibility["progress_reference"])) {
                    $this->verifyProgressReference($eligibility["progress_reference"], $snapshot, $budget);
                }
                $academic = GraduationSchema::curriculum($snapshot);
                $details = [
                    "eligibility_id" => $eligibility["decision_id"],
                    "credential" => [
                        "id" => $operation->value,
                        "proposal" => $proposal,
                        "program" => $academic["program"],
                        "term" => $term,
                        "components" => $academic["components"],
                    ],
                ];
            }
        } else {
            $credential = $state["credential"];
            if ($credential === null) {
                self::invalid("Choose a currently conferred credential.");
            }
            if ($action === "correct") {
                $credential["proposal"]["title"] = $request["title"];
                $credential["proposal"]["honors"] = $request["honors"];
                if ($credential === $state["credential"]) {
                    self::invalid(
                        "Change the credential title or honors before reviewing.",
                    );
                }
                $details = ["credential" => $credential];
            } else {
                $details = ["credential_id" => $credential["id"]];
            }
        }
        return [
            "identity" => $identity,
            "identity_label" => [
                "name" => trim($person->givenName . " " . $person->familyName),
                "institutional_id" => $person->institutionalId->value,
            ],
            "current_credential" => $state["credential"],
            "state_hash" => GraduationSchema::hash($state),
            "program" => $program,
            "details" => $details,
        ];
    }

    private function authorize(
        EntityId $student,
        EntityId $pursuit,
        string $action,
        ?EntityId $expected = null,
    ): EntityId {
        $actor = $this->access->authenticatedUserId();
        if ($action === "owner") {
            if (
                $this->students->assignment($pursuit)->studentId->value !==
                    $student->value ||
                $this->admissions->person(
                    $this->admissions->student($student)->personId,
                )->ownerUserId?->value !== $actor->value
            ) {
                throw new AccessDeniedException();
            }
        } elseif (
            in_array(
                $action,
                ["staff", "eligibility", "confer", "correct", "revoke"],
                true,
            )
        ) {
            $this->curriculum->authorizeRead($student, $pursuit, $actor);
            if ($action !== "staff") {
                $this->access->requirePermission(
                    $action === "eligibility" ? self::REVIEW : self::CONFER,
                );
            }
        } else {
            throw new AccessDeniedException();
        }
        if ($expected !== null && $actor->value !== $expected->value) {
            throw new AccessDeniedException();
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

    private function request(string $action, array $request): void
    {
        try {
            if ($action === "eligibility") {
                GraduationSchema::keys($request, [
                    "proposal",
                    "attested",
                    "history_acknowledged",
                    ...(array_key_exists("progress_reference", $request) ? ["progress_reference"] : []),
                ]);
                if (array_key_exists("progress_reference", $request)) {
                    if (!is_string($request["progress_reference"])) {
                        throw new \InvalidArgumentException();
                    }
                    new EntityId($request["progress_reference"]);
                }
                GraduationSchema::proposal($request["proposal"]);
                if (
                    !is_bool($request["attested"]) ||
                    !is_bool($request["history_acknowledged"])
                ) {
                    throw new \InvalidArgumentException();
                }
            } elseif ($action === "correct") {
                GraduationSchema::keys($request, ["title", "honors"]);
                GraduationSchema::text($request["title"], 200);
                GraduationSchema::text($request["honors"], 200, true);
            } elseif (
                !in_array($action, ["confer", "revoke"], true) ||
                $request !== []
            ) {
                throw new \InvalidArgumentException();
            }
        } catch (\Throwable) {
            self::invalid(
                "Provide valid graduation details and explicit review confirmations.",
            );
        }
    }

    private function verifyProgressReference(
        string $reference,
        DegreeProgressSnapshot $expected,
        HistoryReadBudget $budget,
    ): void {
        $id = new EntityId($reference);
        $source = $this->recordedProgress->read($id, $budget);
        $data = $source?->event->payload()['snapshot'] ?? null;
        if (
            $data === null || $data['student_id'] !== $expected->data['student_id']
            || $data['pursuit_id'] !== $expected->data['pursuit_id']
        ) {
            throw new RecordNotFoundException();
        }
        if ($this->history->verifyOperation($id) !== 1) {
            throw new CorruptHistoryException();
        }
        if (!hash_equals($expected->fingerprint(), new DegreeProgressSnapshot($data)->fingerprint())) {
            self::invalid(trans('The saved progress review does not match this graduation date and current evidence.'));
        }
        $budget->checkTime();
    }

    private function reason(string $reason): void
    {
        if (
            !mb_check_encoding($reason, "UTF-8") ||
            trim($reason) === "" ||
            mb_strlen($reason) > 1000 ||
            preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $reason)
        ) {
            self::invalid("Enter a reason of 1–1,000 characters.");
        }
    }

    private function intent(
        EntityId $student,
        EntityId $pursuit,
        string $action,
        array $request,
        string $revision,
        string $reason,
    ): string {
        return GraduationSchema::hash([
            $student->value,
            $pursuit->value,
            $action,
            $request,
            $revision,
            trim($reason),
        ]);
    }

    private function same(string $expected, string $actual): void
    {
        if (!hash_equals($expected, $actual)) {
            throw new ConcurrentModificationException(
                "Graduation inputs changed. Review again.",
            );
        }
    }

    private static function invalid(string $message): never
    {
        throw new ValidationException([
            ["field" => "graduation", "message" => $message],
        ]);
    }
}
