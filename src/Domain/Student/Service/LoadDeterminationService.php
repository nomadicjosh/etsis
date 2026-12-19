<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Advising\Service\AdvisorProgressAccess;
use Domain\Audit\Repository\AuditTrail;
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
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Event\EnrollmentLoadWasDetermined;
use Domain\Student\Repository\EnrollmentLoadPolicyRepository;
use Domain\Student\Repository\EnrollmentLoadRepository;
use Domain\Student\Repository\LoadDeterminationRepository;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\ValueObject\LoadDeterminationId;
use Domain\Student\ValueObject\LoadDeterminationSnapshot;
use Domain\Student\ValueObject\EnrollmentLoadPolicySelection;

use function Codefy\Framework\Helpers\trans;

final readonly class LoadDeterminationService
{
    public const string PERMISSION = "sis:load:determine";
    public function __construct(
        private EnrollmentLoadService $loads,
        private LoadDeterminationRepository $records,
        private StudentRecordRepository $students,
        private AdmissionsRepository $admissions,
        private EnrollmentLoadRepository $terms,
        private EnrollmentLoadPolicyRepository $policies,
        private HistoricalEventStore $history,
        private StudentAccess $access,
        private AdvisorProgressAccess $advisors,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proofs,
        private LoadDeterminationLedger $ledger,
    ) {
    }
    public function terms(
        EntityId $student,
        EntityId $pursuit,
        string $channel,
        string $search = "",
        ?EntityId $after = null,
    ): array {
        $actor = $this->authorize($student, $pursuit, $channel);
        if (
            !mb_check_encoding($search, "UTF-8") ||
            mb_strlen($search) > 80 ||
            preg_match('/[\x00-\x1f\x7f]/', $search)
        ) {
            throw new ValidationException([
                ["field" => "search", "message" => "Use a term search of up to eighty characters."],
            ]);
        }
        $result = $this->terms->terms(trim($search), $after);
        $this->authorize($student, $pursuit, $channel, $actor);
        return [
            'student_id' => $student->value,
            'pursuit_id' => $pursuit->value,
            'search' => trim($search),
            'after' => $after?->value,
            'for_records' => true,
        ] + $result;
    }
    public function review(
        EntityId $student,
        EntityId $pursuit,
        EntityId $term,
        #[\SensitiveParameter] string $reason,
        ?EnrollmentLoadPolicySelection $selection = null,
    ): array {
        $actor = $this->authorize($student, $pursuit, "staff");
        $this->authorizeSelection($selection, $actor);
        $this->reason($reason);
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $term,
            $reason,
            $actor,
            $selection,
        ): array {
            $snapshot = $this->context($student, $pursuit, $term, new HistoryReadBudget(), $selection);
            $operation = EntityId::generate();
            $revision = $snapshot->fingerprint();
            $intent = $this->intent($student, $pursuit, $term, $revision, $reason);
            $this->authorize($student, $pursuit, "staff", $actor);
            $this->authorizeSelection($selection, $actor);
            return [
                'policy_selection' => $selection?->describe(),
                "operation_id" => $operation->value,
                "revision" => $revision,
                "reason" => trim($reason),
                "result" => $snapshot->view(),
                "review_token" => $this->proofs->issue(
                    "load-determination",
                    "registrar",
                    $student,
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
        EntityId $term,
        EntityId $operation,
        string $revision,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $token,
        ?EnrollmentLoadPolicySelection $selection = null,
    ): array {
        $actor = $this->authorize($student, $pursuit, "staff");
        $this->authorizeSelection($selection, $actor);
        $this->reason($reason);
        $intent = $this->intent($student, $pursuit, $term, $revision, $reason);
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $term,
            $operation,
            $revision,
            $reason,
            $token,
            $actor,
            $intent,
            $selection,
        ): array {
            $this->students->lock($student);
            $budget = new HistoryReadBudget();
            $stored = $this->ledger->restore($operation, $budget);
            if ($stored !== null) {
                return $this->recorded(
                    $stored,
                    $student,
                    $pursuit,
                    $term,
                    $operation,
                    $intent,
                    $token,
                    $actor,
                    $selection,
                );
            }
            $this->proofs->validate(
                $token,
                "load-determination",
                "registrar",
                $student,
                $actor,
                $operation,
                $intent,
            );
            $snapshot = $this->context($student, $pursuit, $term, $budget, $selection);
            $this->same($revision, $snapshot->fingerprint());
            $this->audit->record($actor, "student.load_determined", $operation);
            $this->authorize($student, $pursuit, "staff", $actor);
            $this->proofs->validate(
                $token,
                "load-determination",
                "registrar",
                $student,
                $actor,
                $operation,
                $intent,
            );
            // Preserve the exact facts reviewed, including after the final required audit.
            $this->same(
                $revision,
                $this->context($student, $pursuit, $term, $budget, $selection)->fingerprint(),
            );
            $event = EnrollmentLoadWasDetermined::occur(
                new LoadDeterminationId($operation->value),
                [
                    "operation_id" => $operation->value,
                    "snapshot" => $snapshot->data,
                    "intent" => $intent,
                ],
                ["__aggregate_type" => "enrollment_load_determination"],
            )->withPlayhead(1);
            $at = $this->clock->now();
            if ($at->format("Y-m-d") !== $snapshot->data["as_of_date"]) {
                throw new ConcurrentModificationException(
                    "The determination date changed. Review again.",
                );
            }
            $context = new EventContext($actor, $at, $operation, reason: trim($reason));
            $this->history->append($this->stream($operation), $operation, 0, $context, [$event]);
            $this->records->insert($this->ledger->projection($operation, $snapshot, $context->effectiveAt));
            $this->authorize($student, $pursuit, "staff", $actor);
            $this->authorizeSelection($selection, $actor);
            $this->proofs->validate(
                $token,
                "load-determination",
                "registrar",
                $student,
                $actor,
                $operation,
                $intent,
            );
            return ["status" => "recorded", "operation_id" => $operation->value];
        });
    }
    /**
     * The result of the determination this actor already confirmed under the reviewed proof. It repeats
     * confirm's permission, lock and replay checks and records nothing.
     *
     * @return array{status: string, operation_id: string}
     */
    public function determination(
        EntityId $student,
        EntityId $pursuit,
        EntityId $term,
        EntityId $operation,
        string $revision,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $token,
        ?EnrollmentLoadPolicySelection $selection = null,
    ): array {
        $actor = $this->authorize($student, $pursuit, "staff");
        $this->authorizeSelection($selection, $actor);
        $this->reason($reason);
        $intent = $this->intent($student, $pursuit, $term, $revision, $reason);
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $term,
            $operation,
            $token,
            $actor,
            $intent,
            $selection,
        ): array {
            $this->students->lock($student);
            $stored = $this->ledger->restore($operation, new HistoryReadBudget())
                ?? throw new RecordNotFoundException(
                    trans('This load determination was not recorded. Review it again.'),
                );
            return $this->recorded(
                $stored,
                $student,
                $pursuit,
                $term,
                $operation,
                $intent,
                $token,
                $actor,
                $selection,
            );
        });
    }

    /**
     * Confirm's replay: the stored determination must carry this actor's proof, instruction, scope and
     * policy selection.
     *
     * @return array{status: string, operation_id: string}
     */
    private function recorded(
        StoredEvent $stored,
        EntityId $student,
        EntityId $pursuit,
        EntityId $term,
        EntityId $operation,
        string $intent,
        #[\SensitiveParameter] string $token,
        EntityId $actor,
        ?EnrollmentLoadPolicySelection $selection,
    ): array {
        $this->proofs->validate(
            $token,
            "load-determination",
            "registrar",
            $student,
            $actor,
            $operation,
            $intent,
            true,
        );
        $payload = $stored->event->payload();
        $snapshot = new LoadDeterminationSnapshot($payload["snapshot"]);
        $policy = $snapshot->data['policy'];
        $retainedSelection = ($policy['basis'] ?? null) === 'selected_publication'
        ? new EnrollmentLoadPolicySelection($policy['source'], new EntityId($policy['version_id']))
        : null;
        $this->authorizeSelection($retainedSelection, $actor);
        if (
            $retainedSelection?->describe() !== $selection?->describe() ||
            $stored->context->actor?->value !== $actor->value ||
            $payload["intent"] !== $intent ||
            $snapshot->data["student_id"] !== $student->value ||
            $snapshot->data["pursuit_id"] !== $pursuit->value ||
            $snapshot->data["term"]["id"] !== $term->value
        ) {
            throw new AccessDeniedException();
        }
        $this->authorize($student, $pursuit, "staff", $actor);
        $this->authorizeSelection($retainedSelection, $actor);
        return ["status" => "recorded", "operation_id" => $operation->value];
    }

    /** @return array{status: string, operation_id: string, item: array<string,mixed>} */
    public function receipt(EntityId $student, EntityId $pursuit, EntityId $term, EntityId $operation): array
    {
        $actor = $this->authorize($student, $pursuit, "staff");
        return $this->transactions->run(function () use ($student, $pursuit, $term, $operation, $actor): array {
            $this->students->lock($student);
            $budget = new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
            $stored = $this->ledger->restore($operation, $budget) ?? throw new RecordNotFoundException();
            $snapshot = new LoadDeterminationSnapshot($stored->event->payload()["snapshot"]);
            if (
                $stored->context->actor?->value !== $actor->value ||
                $snapshot->data["student_id"] !== $student->value ||
                $snapshot->data["pursuit_id"] !== $pursuit->value ||
                $snapshot->data["term"]["id"] !== $term->value
            ) {
                throw new RecordNotFoundException();
            }
            $policy = $snapshot->data["policy"];
            $selection = ($policy["basis"] ?? null) === "selected_publication"
                ? new EnrollmentLoadPolicySelection($policy["source"], new EntityId($policy["version_id"]))
                : null;
            $this->authorize($student, $pursuit, "staff", $actor);
            $this->authorizeSelection($selection, $actor);
            $this->audit->record($actor, "student.load_determination_receipt_read", $operation);
            if ($this->ledger->restore($operation, $budget)?->hash !== $stored->hash) {
                throw new CorruptHistoryException();
            }
            $this->authorize($student, $pursuit, "staff", $actor);
            $this->authorizeSelection($selection, $actor);
            $budget->checkTime();
            $view = $snapshot->view();
            unset($view["items"]);
            return [
                "status" => "recorded",
                "operation_id" => $operation->value,
                "item" => $view + [
                    "id" => $operation->value,
                    "recorded_at" => $stored->context->effectiveAt->format(DATE_ATOM),
                ],
            ];
        });
    }

    public function viewRecorded(
        EntityId $student,
        EntityId $pursuit,
        EntityId $term,
        EntityId $reference,
        string $channel,
    ): array {
        $actor = $this->authorize($student, $pursuit, $channel);
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $term,
            $reference,
            $channel,
            $actor,
        ): array {
            $this->students->lock($student);
            $this->authorize($student, $pursuit, $channel, $actor);
            $row = $this->records->find($reference);
            if (
                ($row['student_id'] ?? null) !== $student->value ||
                $row['pursuit_id'] !== $pursuit->value ||
                $row['term_id'] !== $term->value
            ) {
                throw new RecordNotFoundException();
            }
            $budget = new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
            $stored = $this->ledger->restore($reference, $budget) ?? throw new CorruptHistoryException();
            $snapshot = new LoadDeterminationSnapshot($stored->event->payload()['snapshot']);
            if (
                $snapshot->data['student_id'] !== $student->value ||
                $snapshot->data['pursuit_id'] !== $pursuit->value ||
                $snapshot->data['term']['id'] !== $term->value
            ) {
                throw new CorruptHistoryException();
            }
            $this->audit->record($actor, 'student.load_determinations_read', $student);
            if ($this->ledger->restore($reference, $budget)?->hash !== $stored->hash) {
                throw new CorruptHistoryException();
            }
            $this->authorize($student, $pursuit, $channel, $actor);
            $budget->checkTime();
            return [
                'status' => 'recorded',
                'operation_id' => $reference->value,
                'term_id' => $term->value,
                'item' => $this->listedView($snapshot, $stored->context->effectiveAt),
            ];
        });
    }

    public function listing(
        EntityId $student,
        EntityId $pursuit,
        EntityId $term,
        string $channel,
        ?EntityId $after = null,
    ): array {
        $actor = $this->authorize($student, $pursuit, $channel);
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $term,
            $channel,
            $after,
            $actor,
        ): array {
            $rows = $this->records->page($student, $pursuit, $term, $after);
            $boundary = $after === null ? null : $this->records->find($after);
            if (
                $after !== null && (($boundary['student_id'] ?? null) !== $student->value
                || $boundary['pursuit_id'] !== $pursuit->value || $boundary['term_id'] !== $term->value)
            ) {
                throw new RecordNotFoundException();
            }
            $this->audit->record($actor, "student.load_determinations_read", $student);
            $this->authorize($student, $pursuit, $channel, $actor);
            if (
                $this->records->page($student, $pursuit, $term, $after) !== $rows
                || ($after !== null && $this->records->find($after) !== $boundary)
            ) {
                throw new ConcurrentModificationException(trans('Enrollment-load history changed. Reload the page.'));
            }
            $budget = new HistoryReadBudget();
            $items = [];
            foreach ($boundary === null ? $rows : [...$rows, $boundary] as $row) {
                $stored =
                    $this->ledger->restore(new EntityId($row["id"]), $budget) ??
                    throw new CorruptHistoryException();
                $snapshot = new LoadDeterminationSnapshot($stored->event->payload()["snapshot"]);
                if (
                    $snapshot->data["student_id"] !== $student->value ||
                    $snapshot->data["pursuit_id"] !== $pursuit->value ||
                    $snapshot->data["term"]["id"] !== $term->value
                ) {
                    throw new CorruptHistoryException();
                }
                $items[] = $this->listedView(
                    $snapshot,
                    $stored->context->effectiveAt,
                    $channel === 'staff' ? $row['id'] : null,
                );
            }
            $this->authorize($student, $pursuit, $channel, $actor);
            return [
                "student_id" => $student->value,
                "pursuit_id" => $pursuit->value,
                "term_id" => $term->value,
                "after" => $after?->value,
                "items" => array_slice($items, 0, min(10, count($rows))),
                "next_after" => count($rows) > 10 ? $rows[9]["id"] : null,
            ];
        });
    }
    private function listedView(
        LoadDeterminationSnapshot $snapshot,
        \DateTimeImmutable $recordedAt,
        ?string $staffReference = null,
    ): array {
        $view = $snapshot->view();
        unset($view['items']);
        if ($staffReference === null) {
            unset($view['term']['id'], $view['program']['id'], $view['policy']['version_id']);
        } else {
            $view['id'] = $staffReference;
        }
        return $view + ['recorded_at' => $recordedAt->format(DATE_ATOM)];
    }

    private function context(
        EntityId $student,
        EntityId $pursuit,
        EntityId $term,
        HistoryReadBudget $budget,
        ?EnrollmentLoadPolicySelection $selection = null,
    ): LoadDeterminationSnapshot {
        $this->students->lock($student);
        $this->terms->lockTerm($term);
        $assignment = $this->students->assignment($pursuit);
        if ($assignment->studentId->value !== $student->value) {
            throw new AccessDeniedException();
        }
        $this->policies->lockScope($assignment->programId);
        $data = $this->loads->determinationContext($student, $pursuit, $term, $budget, $selection);
        if (
            !in_array($data["status"], ["ready", "not_registered"], true) ||
            $data["term_timing"] !== "current" ||
            $data["policy"]["definition"] === null ||
            count($data["sources"] ?? []) > 50
        ) {
            throw new ValidationException([
                [
                    "field" => "term_id",
                    "message" =>
                        "Record a verified current-term load with a published policy " .
                        "and at most fifty active registrations.",
                ],
            ]);
        }
        $snapshot = [
            "student_id" => $student->value,
            "pursuit_id" => $pursuit->value,
            "term" => $data["term"],
            "program" => array_intersect_key($data["program"], array_flip(["id", "code", "title"])),
            "as_of_date" => $data['reviewed_on'],
            "policy" => $data["policy"],
            "sources" => $data["sources"],
        ];
        if (strlen(json_encode($snapshot, JSON_THROW_ON_ERROR)) > 55000) {
            throw new ValidationException([
                [
                    "field" => "term_id",
                    "message" => "The load evidence exceeds the retained-record size limit.",
                ],
            ]);
        }
        return new LoadDeterminationSnapshot($snapshot);
    }
    private function authorizeSelection(?EnrollmentLoadPolicySelection $selection, EntityId $actor): void
    {
        if (
            $selection !== null &&
            $this->access->requirePermission(EnrollmentLoadPolicyService::PERMISSION)->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
    }

    private function authorize(
        EntityId $student,
        EntityId $pursuit,
        string $channel,
        ?EntityId $expected = null,
    ): EntityId {
        $actor = $this->access->authenticatedUserId();
        if ($channel === "staff") {
            if (
                $this->access->requirePermission("sis:student:read")->value !== $actor->value ||
                $this->access->requirePermission(self::PERMISSION)->value !== $actor->value
            ) {
                throw new AccessDeniedException();
            }
        } elseif ($channel === "advisor") {
            if ($this->advisors->requireAdvisor($student, $pursuit)->value !== $actor->value) {
                throw new AccessDeniedException();
            }
        } elseif ($channel !== "owner") {
            throw new AccessDeniedException();
        }
        $s = $this->admissions->student($student);
        if ($this->students->assignment($pursuit)->studentId->value !== $student->value) {
            throw new AccessDeniedException();
        }
        if (
            $channel === "owner" &&
            $this->admissions->person($s->personId)->ownerUserId?->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        if ($expected !== null && $expected->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }
    private function reason(#[\SensitiveParameter] string $reason): void
    {
        if (
            !mb_check_encoding($reason, "UTF-8") ||
            trim($reason) === "" ||
            mb_strlen($reason) > 1000 ||
            preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $reason)
        ) {
            throw new ValidationException([
                ["field" => "reason", "message" => "Enter a reason of 1–1,000 characters."],
            ]);
        }
    }
    private function intent(
        EntityId $student,
        EntityId $pursuit,
        EntityId $term,
        string $revision,
        string $reason,
    ): string {
        return hash(
            "sha256",
            json_encode(
                [$student->value, $pursuit->value, $term->value, $revision, trim($reason)],
                JSON_THROW_ON_ERROR,
            ),
        );
    }
    private function same(string $expected, string $actual): void
    {
        if (!hash_equals($expected, $actual)) {
            throw new ConcurrentModificationException("Load inputs changed. Review them again.");
        }
    }
    private function stream(EntityId $id): StreamReference
    {
        return new StreamReference(
            new LoadDeterminationId($id->value),
            "enrollment_load_determination",
        );
    }
}
