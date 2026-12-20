<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Service;

use DateTimeImmutable;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Catalog\Repository\CatalogYearRepository;
use Domain\Communications\Service\MessageCipher;
use Domain\DegreeAudit\Event\StudentRequirementsWereAssigned;
use Domain\DegreeAudit\Repository\RequirementsRepository;
use Domain\DegreeAudit\Repository\StudentRequirementsRepository;
use Domain\DegreeAudit\StudentRequirements;
use Domain\DegreeAudit\ValueObject\AuditRequirementsV3;
use Domain\DegreeAudit\ValueObject\PursuitStart;
use Domain\DegreeAudit\ValueObject\StudentRequirementsId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use InvalidArgumentException;
use Throwable;

final readonly class StudentRequirementsService
{
    public const ASSIGN = "sis:degree-audit:assign";
    public function __construct(
        private StudentRequirementsRepository $selections,
        private StudentRecordRepository $records,
        private AdmissionsRepository $admissions,
        private CatalogYearRepository $catalogs,
        private RequirementsRepository $templates,
        private PublishedRequirementsReader $published,
        private HistoricalEventStore $history,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private Clock $clock,
        private \Domain\Student\Service\StudentProgramStatusLedger $programs,
        private ?\Domain\Advising\Service\AdvisorProgressAccess $advisors = null,
    ) {
    }
    /** Authorize the pursuit scope without replaying its selected catalog publications. */
    public function authorizeRead(EntityId $student, EntityId $assignment): EntityId
    {
        $reader = $this->access->authenticatedUserId();
        $this->scope($student, $assignment, verify: false);
        if ($this->access->authenticatedUserId()->value !== $reader->value) {
            throw new AccessDeniedException('The academic reader changed.');
        }
        return $reader;
    }
    /** Read the actual selected pursuit date without resolving catalog publications or inferring a start. */
    public function pursuitStartedOn(EntityId $student, EntityId $assignment, HistoryReadBudget $budget): ?string
    {
        $this->authorizeRead($student, $assignment);
        return $this->transactions->run(function () use ($student, $assignment, $budget): ?string {
            $this->records->lock($student);
            $scope = $this->scope($student, $assignment, $budget);
            $selected = $this->state($assignment, $budget)->selection();
            if ($selected !== null) {
                $this->assertStudentScope($scope, $selected);
            }
            $this->authorizeRead($student, $assignment);
            return $selected['pursuit_started_on'] ?? null;
        });
    }

    /** @return array<string, mixed> */
    public function view(EntityId $student, EntityId $assignment, ?HistoryReadBudget $budget = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $this->authorizeRead($student, $assignment);
        $budget ??= new HistoryReadBudget();
        return $this->transactions->run(function () use ($student, $assignment, $budget, $actor): array {
            $this->records->lock($student);
            $scope = $this->scope($student, $assignment, $budget);
            $state = $this->state($assignment, $budget);
            $selected = $state->selection();
            $requirements = null;
            $completion = null;
            if ($selected !== null) {
                $this->assertStudentScope($scope, $selected);
                $requirements = $this->assignedPublication($scope, $selected, $budget);
                $completion = new PursuitStart($selected["pursuit_started_on"])->anticipatedCompletion(
                    $requirements["definition"]["length_months"],
                );
            }
            $person = $this->admissions->student($student)->personId->value;
            $this->finishRead($student, $assignment, $actor);
            return [
                "student_id" => $student->value,
                "assignment_id" => $assignment->value,
                "person_id" => $person,
                "version" => $state->playhead(),
                "scope" => $scope,
                "selection" =>
                    $selected === null ? null : array_diff_key($selected, ["previous_decision_id" => true]),
                "requirements" => $requirements,
                "anticipated_completion_on" => $completion,
                "cohort_changed" =>
                    $selected !== null &&
                    ($scope["cohort_catalog_id"] !== $selected["cohort_catalog_id"] ||
                        $scope["cohort_binding_revision"] !== $selected["cohort_binding_revision"]),
            ];
        });
    }
    /** Internal calculation input: caller holds the student lock throughout this and academic collection.
     * Reads the selected policy envelope without resolving unused course groups.
     * @return array<string,mixed>|null
     */
    public function calculationContext(
        EntityId $student,
        EntityId $assignment,
        HistoryReadBudget $budget,
    ): ?array {
        $scope = $this->scope($student, $assignment, $budget);
        $selected = $this->state($assignment, $budget)->selection();
        if ($selected === null) {
            return null;
        }
        $this->assertStudentScope($scope, $selected);
        $requirements = $this->published->calculationVersion(
            new EntityId($selected["template_id"]),
            new EntityId($selected["requirements_version_id"]),
            $budget,
        );
        if (
            ($requirements['specialization_id'] ?? null) !== null ||
            $requirements["program_id"] !== $scope["program_id"] ||
            $requirements["academic_year_id"] !== $selected["academic_year_id"]
        ) {
            throw new CorruptHistoryException();
        }
        $this->authorizeRead($student, $assignment);
        return [
            "requirements" => $requirements,
            "cohort_changed" =>
                $scope["cohort_catalog_id"] !== $selected["cohort_catalog_id"] ||
                $scope["cohort_binding_revision"] !== $selected["cohort_binding_revision"],
        ];
    }
    /** Only the current matriculation cohort's published template is available for assignment.
     * @return array<string, mixed>
     */
    public function choices(EntityId $student, EntityId $assignment, ?string $cursor = null): array
    {
        $this->authorizeWrite();
        $scope = $this->scope($student, $assignment);
        $this->assertAssignable($scope);
        $row = $this->templates->find(
            new EntityId($scope["program_id"]),
            new EntityId($scope["academic_year_id"]),
        );
        if ($row === null) {
            return ["items" => [], "next_cursor" => null, "template_id" => null];
        }
        $page = $this->published->page(new EntityId($row["id"]), $cursor);
        foreach ($page["items"] as &$item) {
            $compatible =
            $item["program_version_id"] === null ||
            $item["program_version_id"] === $scope["cohort_catalog_id"];
            $item["assignable"] = $compatible && in_array($item["schema_version"], [3, 4], true);
            $item["assignment_note"] = !$compatible
            ? "This requirement version belongs to a different program catalog revision."
            : (!in_array($item["schema_version"], [3, 4], true)
                    ? "Publish an updated reusable-group composition before assigning this version."
                    : ($item["program_version_id"] === null
                        ? "No program-publication link was recorded for this version."
                        : "Matches the student’s assigned program catalog revision."));
        }
        unset($item);
        return $page + ["template_id" => $row["id"]];
    }
    /** @return array<string, mixed> */
    public function review(
        EntityId $student,
        EntityId $assignment,
        EntityId $template,
        EntityId $version,
        PursuitStart $start,
        #[\SensitiveParameter] string $reason,
    ): array {
        $actor = $this->authorizeWrite();
        if ($start->value > $this->clock->now()->format("Y-m-d")) {
            throw new InvalidArgumentException("The pursuit start date cannot be in the future.");
        }
        $reason = trim($reason);
        if (
            $reason === '' || mb_strlen($reason) > 1000 || !mb_check_encoding($reason, 'UTF-8') ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason)
        ) {
            throw new InvalidArgumentException("Enter a reason of up to 1000 characters.");
        }
        return $this->transactions->run(function () use (
            $student,
            $assignment,
            $template,
            $version,
            $start,
            $reason,
            $actor,
        ): array {
            $this->records->lock($student);
            $budget = new HistoryReadBudget();
            $scope = $this->scope($student, $assignment, $budget);
            $this->assertAssignable($scope);
            $requirements = $this->published->version($template, $version, $budget);
            $this->assertRequirements($scope, $requirements);
            $state = $this->state($assignment, $budget);
            $old = $state->selection();
            if ($old !== null) {
                $this->assertStudentScope($scope, $old);
            }
            $op = EntityId::generate();
            $context = new EventContext($actor, $this->clock->now(), $op, reason: $reason);
            $p = [
                "decision_id" => $op->value,
                "previous_decision_id" => $old["decision_id"] ?? null,
                "student_id" => $student->value,
                "program_id" => $scope["program_id"],
                "template_id" => $template->value,
                "requirements_version_id" => $version->value,
                "academic_year_id" => $scope["academic_year_id"],
                "cohort_catalog_id" => $scope["cohort_catalog_id"],
                "cohort_binding_revision" => $scope["cohort_binding_revision"],
                "pursuit_started_on" => $start->value,
            ];
            $data = [
                "kind" => "student-requirements-review.v1",
                "assignment_id" => $assignment->value,
                "actor_id" => $actor->value,
                "expected_version" => $state->playhead(),
                "scope" => $scope,
                "payload" => $p,
                "effective_at" => $context->describe()["effective_at"],
                "reason" => $reason,
            ];
            $data['confirmation_proof'] = new ReviewProof($this->cipher, $this->clock)->issue(
                'student-requirements',
                'assign',
                $assignment,
                $actor,
                $op,
                $this->proofRevision($data)
            );
            $person = $this->admissions->student($student)->personId->value;
            $this->authorizeActor($actor);
            return [
                'student_id' => $student->value, 'assignment_id' => $assignment->value,
                'person_id' => $person, 'operation_id' => $op->value,
                'version' => $state->playhead(), 'scope' => $scope,
                'before' => $old === null ? null : array_diff_key($old, ['previous_decision_id' => true]),
                "selection" => array_diff_key($p, ["previous_decision_id" => true]),
                "requirements" => $requirements,
                "anticipated_completion_on" => $start->anticipatedCompletion(
                    $requirements["definition"]["length_months"],
                ),
                "reason" => $reason,
                "review_token" => $this->cipher->seal(json_encode($data, JSON_THROW_ON_ERROR)),
            ];
        });
    }
    /** @return array{operation_id: string, first_version: int, last_version: int, event_ids: list<string>} */
    public function assign(
        EntityId $student,
        EntityId $assignment,
        #[\SensitiveParameter] string $token,
    ): array {
        $actor = $this->authorizeWrite();
        $this->authorizeRead($student, $assignment);
        $data = $this->reviewed($student, $assignment, $actor, $token);
        return $this->transactions->run(function () use ($student, $assignment, $data, $actor): array {
            $this->records->lock($student);
            $budget = new HistoryReadBudget();
            $scope = $this->scope($student, $assignment, $budget);
            $state = $this->state($assignment, $budget);
            if ($state->selection() !== null) {
                $this->assertStudentScope($scope, $state->selection());
            }
            $p = $data["payload"];
            $op = new EntityId($p["decision_id"]);
            $event = StudentRequirementsWereAssigned::occur($this->stream($assignment)->aggregateId, $p, [
                "__aggregate_type" => "student_degree_requirements",
            ])->withPlayhead($data["expected_version"] + 1);
            $receipt = $this->history->append(
                $this->stream($assignment),
                $op,
                $data["expected_version"],
                new EventContext(
                    $actor,
                    new DateTimeImmutable($data["effective_at"]),
                    $op,
                    reason: $data["reason"],
                ),
                [$event],
            );
            $new = $receipt["event_ids"] === [(string) $event->eventId()];
            if ($new) {
                $this->validateProof($data, $assignment, $actor, $op);
                $this->assertAssignable($scope);
                if ($scope !== $data["scope"]) {
                    throw new ConcurrentModificationException(
                        "The student program or cohort changed. Review the assignment again.",
                    );
                }
                $this->assertRequirements(
                    $scope,
                    $this->published->version(
                        new EntityId($p["template_id"]),
                        new EntityId($p["requirements_version_id"]),
                        $budget,
                    ),
                );
                $this->selections->project($assignment, $p, $receipt["last_version"]);
                $this->audit->record($actor, "degree_audit.student_requirements_assigned", $assignment);
            }
            $person = $this->admissions->student($student)->personId->value;
            if ($new) {
                if ($this->scope($student, $assignment, $budget) !== $data['scope']) {
                    throw new ConcurrentModificationException("The student program or cohort changed.");
                }
            }
            $this->authorizeActor($actor);
            if ($new) {
                $this->validateProof($data, $assignment, $actor, $op);
                $saved = $this->state($assignment, $budget)->selection();
                if (($saved['decision_id'] ?? null) !== $op->value || $this->history->verifyOperation($op) !== 1) {
                    throw new CorruptHistoryException();
                }
            }
            return $receipt + ['student_id' => $student->value, 'assignment_id' => $assignment->value,
                'person_id' => $person];
        });
    }
    /**
     * The store receipt a confirmed assignment returned. Repeats the assignment's token and actor checks,
     * then finds the recorded decision by its operation and matches it to the reviewed payload, reason and
     * position; appends no event and records no audit entry.
     *
     * @return array<string,mixed>
     */
    public function assigned(
        EntityId $student,
        EntityId $assignment,
        #[\SensitiveParameter] string $token,
    ): array {
        $actor = $this->authorizeWrite();
        $this->authorizeRead($student, $assignment);
        $data = $this->reviewed($student, $assignment, $actor, $token);
        return $this->transactions->run(function () use ($student, $assignment, $data, $actor): array {
            $this->records->lock($student);
            $budget = new HistoryReadBudget();
            $scope = $this->scope($student, $assignment, $budget);
            $op = new EntityId($data["payload"]["decision_id"]);
            $found = null;
            $observe = static function (StoredEvent $stored) use ($op, &$found): void {
                if ($stored->operation?->value === $op->value) {
                    if ($found !== null) {
                        throw new CorruptHistoryException();
                    }
                    $found = $stored;
                }
            };
            new StudentRequirementsReader($this->selections, $this->history)->read($assignment, $budget, $observe);
            if ($found === null) {
                throw new RecordNotFoundException(
                    \Codefy\Framework\Helpers\trans('This requirement assignment was not recorded. Review it again.'),
                );
            }
            if (
                !($found->event instanceof StudentRequirementsWereAssigned) ||
                $found->context->actor?->value !== $actor->value ||
                $found->context->reason !== $data["reason"] ||
                $found->context->correlation?->value !== $op->value ||
                self::ordered($found->event->payload()) !== self::ordered($data["payload"]) ||
                $found->event->playhead() !== $data["expected_version"] + 1
            ) {
                throw new ConcurrentModificationException(
                    \Codefy\Framework\Helpers\trans('This operation reference has already been used.'),
                );
            }
            $this->assertStudentScope($scope, $found->event->payload());
            $person = $this->admissions->student($student)->personId->value;
            $this->authorizeActor($actor);
            if ($this->history->verifyOperation($op) !== 1) {
                throw new CorruptHistoryException();
            }
            return [
                "operation_id" => $op->value,
                "first_version" => $found->event->playhead(),
                "last_version" => $found->event->playhead(),
                "event_ids" => [(string) $found->event->eventId()],
            ] + ['student_id' => $student->value, 'assignment_id' => $assignment->value, 'person_id' => $person];
        });
    }

    /**
     * Stored payloads come back with sorted keys; compare them by content, not insertion order.
     *
     * @param array<array-key,mixed> $value
     * @return array<array-key,mixed>
     */
    private static function ordered(array $value): array
    {
        ksort($value);
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::ordered($item);
            }
        }
        return $value;
    }

    /**
     * Opens a requirement assignment review issued to this actor for this student and assignment.
     *
     * @return array<string,mixed>
     */
    private function reviewed(
        EntityId $student,
        EntityId $assignment,
        EntityId $actor,
        #[\SensitiveParameter] string $token,
    ): array {
        try {
            if (strlen($token) > 32768) {
                throw new InvalidArgumentException();
            }
            $data = json_decode($this->cipher->open($token), true, 16, JSON_THROW_ON_ERROR);
            if (
                !is_array($data) ||
                ($data["kind"] ?? null) !== "student-requirements-review.v1" ||
                ($data["assignment_id"] ?? null) !== $assignment->value ||
                ($data["payload"]["student_id"] ?? null) !== $student->value
            ) {
                throw new InvalidArgumentException();
            }
        } catch (Throwable) {
            throw new InvalidArgumentException("Review the student requirement assignment again.");
        }
        if ($data["actor_id"] !== $actor->value) {
            throw new AccessDeniedException("This review belongs to another staff member.");
        }
        return $data;
    }
    private function authorizeActor(EntityId $actor): void
    {
        if ($this->authorizeWrite()->value !== $actor->value) {
            throw new AccessDeniedException('The assignment reviewer changed.');
        }
    }
    /** @param array<string,mixed> $data */
    private function proofRevision(array $data): string
    {
        return hash('sha256', json_encode([
            $data['scope'], $data['payload'], $data['expected_version'], $data['effective_at'], $data['reason'],
        ], JSON_THROW_ON_ERROR));
    }
    /** @param array<string,mixed> $data */
    private function validateProof(array $data, EntityId $assignment, EntityId $actor, EntityId $operation): void
    {
        new ReviewProof($this->cipher, $this->clock)->validate(
            $data['confirmation_proof'] ?? '',
            'student-requirements',
            'assign',
            $assignment,
            $actor,
            $operation,
            $this->proofRevision($data)
        );
    }
    private function assignedPublication(array $scope, array $selected, HistoryReadBudget $budget): array
    {
        $requirements = $this->published->version(
            new EntityId($selected['template_id']),
            new EntityId($selected['requirements_version_id']),
            $budget,
        );
        if (
            ($requirements['specialization_id'] ?? null) !== null ||
            $requirements['program_id'] !== $scope['program_id'] ||
            $requirements['academic_year_id'] !== $selected['academic_year_id']
        ) {
            throw new CorruptHistoryException();
        }
        return $requirements;
    }

    public function receipt(EntityId $student, EntityId $assignment, EntityId $operation): ?array
    {
        $actor = $this->authorizeWrite();
        return $this->transactions->run(function () use ($student, $assignment, $operation, $actor): ?array {
            $this->records->lock($student);
            $budget = new HistoryReadBudget();
            $scope = $this->scope($student, $assignment, $budget);
            $found = null;
            $observe = static function (StoredEvent $stored) use ($operation, $actor, &$found): void {
                if (
                    $stored->operation?->value === $operation->value &&
                    $stored->context->actor?->value === $actor->value
                ) {
                    if ($found !== null) {
                        throw new CorruptHistoryException();
                    }
                    $found = $stored;
                }
            };
            new StudentRequirementsReader($this->selections, $this->history)->read($assignment, $budget, $observe);
            $this->authorizeActor($actor);
            if ($found === null) {
                return null;
            }
            $selected = $found->event->payload();
            $this->assertStudentScope($scope, $selected);
            if (
                $selected['decision_id'] !== $operation->value ||
                $found->context->correlation?->value !== $operation->value
            ) {
                throw new CorruptHistoryException();
            }
            $requirements = $this->assignedPublication($scope, $selected, $budget);
            $person = $this->admissions->student($student)->personId->value;
            $this->audit->record($actor, 'degree.assignment_receipt', $assignment);
            $this->finishRead($student, $assignment, $actor);
            $this->authorizeActor($actor);
            $currentScope = $this->scope($student, $assignment, $budget);
            if (
                $this->admissions->student($student)->personId->value !== $person ||
                $this->assignedPublication($currentScope, $selected, $budget) !== $requirements
            ) {
                throw new ConcurrentModificationException(
                    \Codefy\Framework\Helpers\trans('The requirements changed. Check the reference again.')
                );
            }
            if ($this->history->verifyOperation($operation) !== 1) {
                throw new CorruptHistoryException();
            }
            $budget->checkTime();
            return [
                'student_id' => $student->value,
                'assignment_id' => $assignment->value,
                'person_id' => $person,
                'operation_id' => $operation->value,
                'version' => $found->event->playhead(),
                'recorded_at' => $found->recordedAt->format(DATE_ATOM),
                'selection' => array_diff_key($selected, ['previous_decision_id' => true]),
                'requirements' => [
                    'version' => $requirements['version'],
                    'version_id' => $requirements['version_id'],
                    'template_id' => $requirements['template_id'],
                    'definition' => ['name' => $requirements['definition']['name']],
                ],
            ];
        });
    }

    /** Curated decision references. Protected reasons and actors are deliberately absent.
     * @return array<string, mixed>
     */
    public function history(
        EntityId $student,
        EntityId $assignment,
        ?string $cursor = null,
        ?HistoryReadBudget $budget = null,
    ): array {
        $actor = $this->access->authenticatedUserId();
        $this->authorizeRead($student, $assignment);
        return $this->transactions->run(function () use ($student, $assignment, $cursor, $budget, $actor): array {
            $this->records->lock($student);
            $budget ??= new HistoryReadBudget();
            $scope = $this->scope($student, $assignment, $budget);
            $root = $this->state($assignment, $budget);
            $page = $budget->page($this->history, $this->stream($assignment), $cursor, 10);
            $items = [];
            foreach ($page->events as $stored) {
                $p = $stored->event->payload();
                $this->assertStudentScope($scope, $p);
                $items[] = array_diff_key($p, ["previous_decision_id" => true]) + [
                    "version" => $stored->event->playhead(),
                    "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
                    "effective_at" => $stored->context->describe()["effective_at"],
                ];
            }
            $person = $this->admissions->student($student)->personId->value;
            $this->finishRead($student, $assignment, $actor);
            return ['student_id' => $student->value, 'assignment_id' => $assignment->value,
                'person_id' => $person, 'version' => $root->playhead(), 'scope' => $scope,
                'items' => $items, 'next_cursor' => $page->nextCursor];
        });
    }
    private function finishRead(EntityId $student, EntityId $assignment, EntityId $actor): void
    {
        $this->authorizeRead($student, $assignment);
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException('The requirements reader changed.');
        }
    }
    private function authorizeWrite(): EntityId
    {
        $actor = $this->access->requirePermission(self::ASSIGN);
        $this->access->requirePermission("sis:student:read");
        return $actor;
    }
    /** @return array<string, mixed> */
    private function scope(
        EntityId $student,
        EntityId $assignment,
        ?HistoryReadBudget $budget = null,
        bool $verify = true
    ): array {
        $this->access->authenticatedUserId();
        $record = $this->admissions->student($student);
        try {
            $this->access->requireOwnerOrPermission(
                $this->admissions->person($record->personId)->ownerUserId,
                "sis:student:read",
            );
        } catch (\Domain\Shared\Exception\AccessDeniedException $denied) {
            if ($this->advisors === null) {
                throw $denied;
            }
            $this->advisors->requireAdvisor($student, $assignment);
        }
        $a = $this->records->assignment($assignment);
        if ($a->studentId->value !== $student->value) {
            throw new RecordNotFoundException("Student program not found.");
        }
        if ($verify) {
            $this->programs->verify($a, $budget);
        }
        $b = $this->catalogs->binding($assignment);
        $release = $b === null ? null : $this->catalogs->release(new EntityId($b["catalog_id"]));
        if ($release !== null && $release["program_id"] !== $a->programId->value) {
            throw new CorruptHistoryException();
        }
        return [
            "student_id" => $student->value,
            "program_id" => $a->programId->value,
            "entry_term_id" => $a->entryTermId->value,
            "status" => $a->status,
            "academic_year_id" => $release["year_id"] ?? null,
            "cohort_catalog_id" => $b["catalog_id"] ?? null,
            "cohort_binding_revision" => $b["version"] ?? null,
        ];
    }
    /** @param array<string, mixed> $scope */
    private function assertAssignable(array $scope): void
    {
        if ($scope["status"] !== "active") {
            throw new InvalidArgumentException(
                "Reopen this program assignment before changing its degree requirements.",
            );
        }
        if ($scope["academic_year_id"] === null) {
            throw new InvalidArgumentException(
                "Review this program’s matriculation cohort before assigning requirements.",
            );
        }
    }
    /** @param array<string, mixed> $scope
     * @param array<string, mixed> $requirements */
    private function assertRequirements(array $scope, array $requirements): void
    {
        if (($requirements['specialization_id'] ?? null) !== null) {
            throw new InvalidArgumentException(
                'Specialization requirements cannot replace a student’s degree baseline.',
            );
        }
        if (
            ($requirements["program_version_id"] ?? null) !== null &&
            $requirements["program_version_id"] !== $scope["cohort_catalog_id"]
        ) {
            throw new InvalidArgumentException(
                "Choose requirements published for this student's assigned program catalog revision. " .
                    "Changing a cohort requires its own reviewed decision.",
            );
        }
        if (
            $requirements["program_id"] !== $scope["program_id"] ||
            $requirements["academic_year_id"] !== $scope["academic_year_id"]
        ) {
            throw new InvalidArgumentException(
                "Choose published requirements for this program and its matriculation cohort.",
            );
        }
        if (!in_array($requirements["schema_version"], [3, 4], true)) {
            throw new InvalidArgumentException(
                "Publish a degree composition with explicit reusable groups and policies before assigning it.",
            );
        }
        new AuditRequirementsV3($requirements["definition"])->assertPublishable();
    }
    /** @param array<string, mixed> $scope
     * @param array<string, mixed> $selected */
    private function assertStudentScope(array $scope, array $selected): void
    {
        if (
            $scope["student_id"] !== $selected["student_id"] ||
            $scope["program_id"] !== $selected["program_id"]
        ) {
            throw new CorruptHistoryException();
        }
    }
    private function stream(EntityId $assignment): StreamReference
    {
        return new StreamReference(
            new StudentRequirementsId($assignment->value),
            "student_degree_requirements",
        );
    }
    private function state(EntityId $assignment, ?HistoryReadBudget $budget = null): StudentRequirements
    {
        return new StudentRequirementsReader($this->selections, $this->history)->read(
            $assignment,
            $budget ?? new HistoryReadBudget(),
        );
    }
}
