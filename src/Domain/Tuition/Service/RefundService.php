<?php

declare(strict_types=1);

namespace Domain\Tuition\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\Service\FinancialCommandPolicy;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Event\RefundAssignmentWasRecorded;
use Domain\Tuition\Event\RefundPolicyWasRecorded;
use Domain\Tuition\ValueObject\RefundCredit;
use Domain\Tuition\ValueObject\RefundSchema;

final readonly class RefundService
{
    public function __construct(
        private RefundLedger $settings,
        private TuitionLedger $bills,
        private TuitionService $tuition,
        private AccountRepository $accounts,
        private AdmissionsRepository $admissions,
        private RegistrationRepository $registrations,
        private LedgerControl $control,
        private StudentAccess $access,
        private FinancialCommandPolicy $commands,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private MessageCipher $cipher,
        private HistoricalEventEvidence $evidence,
    ) {
    }
    private function staff(bool $write = false, bool $setup = false): EntityId
    {
        $actor = $this->access->requirePermission("sis:finance:read");
        $this->commands->assertActor($actor, "sis:student:read");
        if ($write) {
            $this->commands->assertActor($actor, "sis:finance:post");
        }
        if ($setup) {
            $this->commands->assertActor($actor, "sis:finance:ledger");
        }
        return $actor;
    }
    private function same(
        EntityId $actor,
        bool $write = false,
        bool $setup = false,
    ): void {
        if ($this->staff($write, $setup)->value !== $actor->value) {
            throw new AccessDeniedException();
        }
    }
    public function policies(?EntityId $after = null): array
    {
        $actor = $this->staff();
        return $this->transactions->run(function () use ($after, $actor): array {
            $rows = $this->settings->records->page("policies", $after);
            $this->audit->record($actor, 'tuition.refund_policies_read', $actor);
            $this->same($actor);
            if ($this->settings->records->page("policies", $after) !== $rows) {
                throw new ConcurrentModificationException();
            }
            $items = [];
            foreach ($rows as $row) {
                $items[] = $this->settings->setting("policies", new EntityId($row["id"])) ??
                    throw new CorruptHistoryException();
            }
            return [
                "after" => $after?->value,
                "items" => array_slice($items, 0, 20),
                "next_after" => count($rows) > 20 ? $rows[19]["id"] : null,
            ];
        });
    }
    public function policy(EntityId $id): array
    {
        $actor = $this->staff();
        $record =
        $this->settings->setting("policies", $id) ??
        throw new RecordNotFoundException();
        $this->same($actor);
        return $record;
    }

    public function settingReceipt(
        EntityId $operation,
        ?string $scope = null,
        ?EntityId $target = null,
    ): ?array {
        $actor = $this->staff(true, true);
        if (
            ($scope === null) !== ($target === null) ||
            $scope !== null && !in_array($scope, ['account', 'schedule'], true)
        ) {
            throw new \InvalidArgumentException();
        }
        return $this->transactions->run(function () use ($operation, $scope, $target, $actor): ?array {
            $this->control->records->lock();
            $this->same($actor, true, true);
            $events = $this->evidence->operationEvents($operation);
            $stored = $events[0] ?? null;
            if ($stored === null || $stored->context->actor?->value !== $actor->value) {
                return null;
            }
            $kind = $target === null ? 'policies' : 'assignments';
            $event = $stored->event;
            if (
                $target === null ? !$event instanceof RefundPolicyWasRecorded
                    : !$event instanceof RefundAssignmentWasRecorded
            ) {
                return null;
            }
            $id = new EntityId((string) $event->aggregateId());
            $p = $event->payload();
            $definition = $p['definition'];
            if (
                $target !== null && ($definition['scope'] !== $scope || $definition['scope_id'] !== $target->value ||
                    RefundLedger::assignmentId($scope, $target)->value !== $id->value)
            ) {
                return null;
            }
            if (
                count($events) !== 1 || $stored->operation?->value !== $operation->value ||
                $p['operation_id'] !== $operation->value ||
                $stored->context->correlation?->value !== $operation->value ||
                $stored->context->origin !== 'command' || $stored->context->reason === null ||
                $p['intent'] !== LedgerSchema::hash([$definition, $stored->context->reason])
            ) {
                throw new CorruptHistoryException();
            }
            $context = $target === null ? null : $this->target($scope, $target);
            $current = $this->settings->setting($kind, $id) ?? throw new CorruptHistoryException();
            $this->audit->record($actor, 'tuition.refund_setting_receipt_read', $id);
            $this->same($actor, true, true);
            $verified = $this->evidence->operationEvents($operation);
            if (
                count($verified ?? []) !== 1 ||
                (string) $verified[0]->event->eventId() !== (string) $event->eventId() ||
                $this->settings->setting($kind, $id) !== $current || $current['version'] < $event->playhead() ||
                ($target !== null && $this->target($scope, $target) !== $context)
            ) {
                throw new CorruptHistoryException();
            }
            return ['kind' => $kind, 'id' => $id->value, 'scope' => $scope, 'scope_id' => $target?->value,
                'student_id' => $context['student_id'] ?? null, 'bill_id' => $context['bill_id'] ?? null,
                'person_id' => $context['person_id'] ?? null,
                'operation_id' => $operation->value, 'version' => $event->playhead(),
                'recorded_at' => $stored->recordedAt->format(DATE_ATOM),
                'definition' => $definition, 'current' => $current];
        });
    }
    private function target(string $scope, EntityId $id): array
    {
        if ($scope === "schedule") {
            $r =
            $this->bills->setting("schedules", $id) ??
            throw new RecordNotFoundException();
            return ["label" => $r["definition"]["name"], "bill_id" => null];
        }
        if ($scope !== "account") {
            throw new \InvalidArgumentException();
        }
        $account = $this->accounts->get(new AccountId($id->value));
        $bill = TuitionLedger::billId(
            $account->studentId(),
            $account->termId(),
        );
        $detail = $this->tuition->bill($bill);
        $row = $this->bills->records->account(
            $account->studentId(),
            $account->termId(),
        );
        if (($row["id"] ?? null) !== $id->value) {
            throw new CorruptHistoryException();
        }
        return [
            "label" => $detail["student_label"] . " · " . $detail["term_label"],
            "bill_id" => $bill->value,
            'student_id' => $account->studentId()->value,
            'person_id' => $this->admissions->student($account->studentId())->personId->value,
        ];
    }
    public function assignment(string $scope, EntityId $id): array
    {
        $actor = $this->staff();
        $target = $this->target($scope, $id);
        $r = $this->settings->setting(
            "assignments",
            RefundLedger::assignmentId($scope, $id),
        );
        $this->same($actor);
        return $target + [
            "scope" => $scope,
            "scope_id" => $id->value,
            "record" => $r,
        ];
    }
    private function review(
        string $kind,
        EntityId $id,
        int $version,
        array $definition,
        string $reason,
        EntityId $actor,
        array $basis = [],
    ): array {
        $reason = $this->commands->reason($reason);
        $data = [
            "purpose" => "tuition.refund.review",
            "kind" => $kind,
            "id" => $id->value,
            "version" => $version,
            "definition" => $definition,
            "reason" => $reason,
            "actor" => $actor->value,
            "basis" => $basis,
            "operation" => EntityId::generate()->value,
            "issued" => $this->clock->now()->getTimestamp(),
        ];
        return [
            'operation_id' => $data['operation'],
            "definition" => $definition,
            "reason" => $reason,
            "review_token" => $this->cipher->seal(
                json_encode($data, JSON_THROW_ON_ERROR),
            ),
        ];
    }
    public function reviewPolicy(
        ?EntityId $id,
        int $version,
        array $definition,
        string $reason,
    ): array {
        $actor = $this->staff(true, true);
        $id ??= EntityId::generate();
        RefundSchema::policy($definition);
        $current = $this->settings->setting("policies", $id);
        if (($current["version"] ?? 0) !== $version) {
            throw new ConcurrentModificationException();
        }
        $this->same($actor, true, true);
        return $this->review(
            "policies",
            $id,
            $version,
            $definition,
            $reason,
            $actor,
        );
    }
    public function reviewAssignment(
        string $scope,
        EntityId $target,
        string $mode,
        ?EntityId $policy,
        int $version,
        string $reason,
    ): array {
        $actor = $this->staff(true, true);
        $d = [
            "scope" => $scope,
            "scope_id" => $target->value,
            "mode" => $mode,
            "policy_id" => $policy?->value,
        ];
        RefundSchema::assignment($d);
        $this->target($scope, $target);
        $id = RefundLedger::assignmentId($scope, $target);
        if (
            ($this->settings->setting("assignments", $id)["version"] ?? 0) !==
            $version
        ) {
            throw new ConcurrentModificationException();
        }
        $source =
        $policy === null
        ? null
        : $this->settings->setting("policies", $policy) ??
        throw new RecordNotFoundException();
        $this->same($actor, true, true);
        return $this->review(
            "assignments",
            $id,
            $version,
            $d,
            $reason,
            $actor,
            ["policy_event_id" => $source["event_id"] ?? null],
        );
    }
    private function lockBill(EntityId $id, EntityId $actor): void
    {
        $detail = $this->tuition->bill($id);
        $student = $this->admissions->student(
            new EntityId($detail["student_id"]),
        );
        $this->registrations->lockPerson($student->personId);
        $this->registrations->lockStudent($student->id);
        $this->control->records->lock();
        $this->same($actor, true);
    }
    private function scope(
        EntityId $bill,
        string $mode,
        ?EntityId $expected = null,
    ): array {
        $actor =
        $mode === "owner"
        ? $this->access->authenticatedUserId()
        : $this->staff();
        if (
            !in_array($mode, ["owner", "staff"], true) ||
            ($expected !== null && $actor->value !== $expected->value)
        ) {
            throw new AccessDeniedException();
        }
        $row =
        $this->bills->records->find("bills", $bill) ??
        throw new RecordNotFoundException();
        $student = $this->admissions->student(new EntityId($row["student_id"]));
        $person = $this->admissions->person($student->personId);
        if (
            $mode === "owner" &&
            $person->ownerUserId?->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        return [
            "actor" => $actor,
            "student_label" =>
                $person->institutionalId->value .
                " · " .
                $person->givenName .
                " " .
                $person->familyName,
            "term_label" => $this->bills->records->termLabel(
                new EntityId($row["term_id"]),
            ),
        ];
    }
    private function captured(
        EntityId $id,
        string $mode,
        ?\Domain\Shared\EventSourcing\HistoryReadBudget $budget = null,
    ): array {
        $row =
        $this->settings->records->find("cases", $id) ??
        throw new RecordNotFoundException();
        $bill = new EntityId($row["bill_id"]);
        $detail = $this->scope($bill, $mode);
        $root = $this->bills->bill($bill, $budget);
        $case =
        $root->state()["refunds"][$id->value] ??
        throw new CorruptHistoryException();
        if (
            $row["status"] !== $case["status"] ||
            $row["source_hash"] !== LedgerSchema::hash($case)
        ) {
            throw new CorruptHistoryException();
        }
        return [$bill, $root, $case, $detail];
    }
    public function cases(
        ?EntityId $after = null,
        ?EntityId $bill = null,
        string $mode = "staff",
    ): array {
        $actor =
        $mode === "owner"
        ? $this->access->authenticatedUserId()
        : $this->staff();
        if (
            !in_array($mode, ["owner", "staff"], true) ||
            ($mode === "owner" && $bill === null)
        ) {
            throw new AccessDeniedException();
        }
        if ($bill !== null) {
            $this->scope($bill, $mode, $actor);
        }
        $rows = $this->settings->records->page("cases", $after, $bill);
        $items = [];
        $budget = new \Domain\Shared\EventSourcing\HistoryReadBudget(
            maximumEvents: 2000,
            maximumBytes: 8388608,
        );
        foreach (array_slice($rows, 0, 20) as $r) {
            $detail = $this->case(new EntityId($r["id"]), $mode, $budget);
            $items[] = array_intersect_key($detail, array_flip([
                'id', 'bill_id', 'student_id', 'term_id', 'status', 'student_label', 'currency',
                'section_label', 'effective_on',
            ]));
        }
        if ($mode === "staff") {
            $this->same($actor);
        }
        if ($bill !== null) {
            $this->scope($bill, $mode, $actor);
        }
        return [
            "bill_id" => $bill?->value,
            "after" => $after?->value,
            "items" => $items,
            "next_after" => count($rows) > 20 ? $rows[19]["id"] : null,
        ];
    }
    public function case(
        EntityId $id,
        string $mode = "staff",
        ?\Domain\Shared\EventSourcing\HistoryReadBudget $budget = null,
    ): array {
        $actor =
        $mode === "owner"
        ? $this->access->authenticatedUserId()
        : $this->staff();
        if (!in_array($mode, ["owner", "staff"], true)) {
            throw new AccessDeniedException();
        }
        [$bill, $root, $case, $detail] = $this->captured($id, $mode, $budget);
        $this->scope($bill, $mode, $actor);
        $approved = $case['status'] === 'approved' ? array_column($case['decision'], 'minor', 'source_id') : null;
        return [
            "id" => $id->value,
            "bill_id" => $bill->value,
            "version" => $root->playhead(),
            "status" => $case["status"],
            ...($mode === 'staff' ? [
                'student_id' => $root->state()['student_id'],
                'term_id' => $root->state()['term_id'],
            ] : []),
            "student_label" => $detail["student_label"],
            "term_label" => $detail["term_label"],
            "currency" => $case["currency"],
            "section_label" => $case["section_label"],
            "effective_on" => $case["effective_on"],
            "anchor_on" => $case["anchor_on"],
            "policy_name" => $case["policy"]["definition"]["name"],
            "basis_points" => RefundSchema::percent(
                $case["policy"]["definition"],
                $case["anchor_on"],
                $case["effective_on"],
            ),
            "lines" => array_map(
                static fn(array $line): array =>
                    ($mode === 'staff' ? ['source_id' => $line['source_id']] : []) + [
                        'name' => $line['name'],
                        'invoice_id' => $line['invoice_id'],
                        'original_minor' => $line['original_minor'],
                        'eligible_minor' => $line['eligible_minor'],
                        'offset_minor' => $line['offset_minor'],
                        'available_minor' => max(
                            0,
                            $line['original_minor'] - $line['credited_minor'] - $line['reserved_minor'],
                        ),
                        'minor' => $line['minor'],
                        'approved_minor' => $approved === null ? null : $approved[$line['source_id']],
                    ],
                $case["lines"],
            ),
            "decision_minor" => isset($case["decision"])
                ? array_sum(array_column($case["decision"], "minor"))
                : null,
        ];
    }

    public function ownerWithdrawal(EntityId $operation): array
    {
        $actor = $this->access->authenticatedUserId();
        $id = RefundCalculator::withdrawalId($operation);
        [$bill, , $case] = $this->captured($id, 'owner');
        if ($case['drop_operation_id'] !== $operation->value || $case['id'] !== $id->value) {
            throw new CorruptHistoryException();
        }
        $this->scope($bill, 'owner', $actor);
        return [
            'operation_id' => $operation->value,
            'id' => $id->value,
            'enrollment_id' => $case['enrollment_id'],
            'effective_on' => $case['effective_on'],
            'early' => $case['early'],
            'status' => $case['status'],
            'currency' => $case['currency'],
            'minor' => array_sum(array_column($case['lines'], 'minor')),
            'decision_minor' => isset($case['decision']) ? array_sum(array_column($case['decision'], 'minor')) : null,
        ];
    }

    private function account(EntityId $bill): \Domain\Finance\StudentAccount
    {
        $state = $this->bills->bill($bill)->state();
        $row =
        $this->bills->records->account(
            new EntityId($state["student_id"]),
            new EntityId($state["term_id"]),
        ) ?? throw new CorruptHistoryException();
        $account = $this->accounts->get(new AccountId($row["id"]));
        if (
            $account->studentId()->value !== $state["student_id"] ||
            $account->termId()->value !== $state["term_id"] ||
            $account->balance()->currency !==
                $state["snapshot"]["definition"]["currency"]
        ) {
            throw new CorruptHistoryException();
        }
        return $account;
    }
    public function reviewCase(
        EntityId $id,
        int $version,
        string $action,
        array $edits,
        string $reason,
    ): array {
        $actor = $this->staff(true);
        return $this->transactions->run(function () use (
            $id,
            $version,
            $action,
            $edits,
            $reason,
            $actor,
        ): array {
            [$bill] = $this->captured($id, "staff");
            $this->lockBill($bill, $actor);
            [, $root, $case] = $this->captured($id, "staff");
            if (
                $case["status"] !== "pending" ||
                $root->playhead() !== $version
            ) {
                throw new ConcurrentModificationException();
            }
            $account = $this->account($bill);
            $lines = [];
            $choices = [];
            foreach ($edits as $edit) {
                LedgerSchema::keys($edit, ["source_id", "minor"]);
                if (
                    isset($choices[$edit["source_id"]]) ||
                    !is_int($edit["minor"]) ||
                    $edit["minor"] < 0
                ) {
                    throw new \InvalidArgumentException();
                }
                $choices[$edit["source_id"]] = $edit["minor"];
            }
            if (count($choices) !== count($case["lines"])) {
                throw new \InvalidArgumentException();
            }
            foreach ($case["lines"] as $l) {
                $entry =
                    $account->entry(new EntityId($l["source_id"])) ??
                    throw new CorruptHistoryException();
                $minor =
                    $choices[$l["source_id"]] ??
                    throw new \InvalidArgumentException();
                if (
                    $minor > $l["minor"] ||
                    ($action === "decline" && $minor !== 0) ||
                    $minor >
                        ($entry["reversed"]
                            ? 0
                            : $entry["remaining_charge_minor"])
                ) {
                    throw new ConcurrentModificationException();
                }
                if ($minor > 0) {
                    $account->creditBalance(
                        new EntityId($l["source_id"]),
                        new Money($minor, $case["currency"]),
                    );
                }
                $lines[] = ["source_id" => $l["source_id"], "minor" => $minor];
            }
            if (
                $account->balance()->minor -
                    array_sum(array_column($lines, "minor")) <
                -Money::MAX_MINOR
            ) {
                throw new \DomainException(
                    "The credit exceeds the supported account balance limit.",
                );
            }
            $d = [
                "case_id" => $id->value,
                "enrollment_id" => $case["enrollment_id"],
                "action" => $action,
                "lines" => $lines,
            ];
            RefundSchema::decision($d);
            return $this->review(
                "credit",
                $bill,
                $version,
                $d,
                $reason,
                $actor,
                [
                    "account_position" => $account->playhead(),
                    "case_hash" => LedgerSchema::hash($case),
                ],
            );
        });
    }
    public function decisionReceipt(EntityId $id, EntityId $operation): ?array
    {
        $actor = $this->staff(true);
        return $this->transactions->run(function () use ($id, $operation, $actor): ?array {
            $budget = new \Domain\Shared\EventSourcing\HistoryReadBudget();
            [$bill, $root, $case] = $this->captured($id, 'staff', $budget);
            $this->scope($bill, 'staff', $actor);
            $this->same($actor, true);
            if (($case['decision_operation_id'] ?? null) !== $operation->value) {
                return null;
            }
            $evidence = $this->bills->decisionEvidence($root, $bill, $operation, $actor, $this->evidence);
            if ($evidence === null) {
                return null;
            }
            [$payload, $stored] = $evidence;
            $details = $payload['details'];
            if (
                $payload['action'] !== 'refund_decided' || $details['case_id'] !== $id->value
                || $details['enrollment_id'] !== $case['enrollment_id'] || $details['lines'] !== $case['decision']
                || ($details['action'] === 'approve' ? 'approved' : 'declined') !== $case['status']
            ) {
                throw new CorruptHistoryException();
            }
            $this->audit->record($actor, 'tuition.refund_decision_receipt_read', $id);
            $this->same($actor, true);
            [$currentBill, $currentRoot, $currentCase] = $this->captured($id, 'staff', $budget);
            $this->scope($bill, 'staff', $actor);
            $verified = $this->bills->decisionEvidence($currentRoot, $bill, $operation, $actor, $this->evidence);
            if (
                $currentBill->value !== $bill->value || $currentCase !== $case || $verified === null
                || (string) $verified[1]->event->eventId() !== (string) $stored->event->eventId()
            ) {
                throw new CorruptHistoryException();
            }
            $this->same($actor, true);
            $budget->checkTime();
            return [
                'operation_id' => $operation->value,
                'case_id' => $id->value,
                'bill_id' => $bill->value,
                'student_id' => $root->state()['student_id'],
                'term_id' => $root->state()['term_id'],
                'status' => $case['status'],
                'currency' => $case['currency'],
                'lines' => $case['decision'],
                'recorded_at' => $stored->recordedAt->format(DATE_ATOM),
            ];
        });
    }

    private function fresh(array $p): void
    {
        $age = $this->clock->now()->getTimestamp() - $p["issued"];
        if ($age < 0 || $age >= 1200) {
            throw new ConcurrentModificationException();
        }
    }
    /**
     * Reads back the result of a confirmed refund review without recording anything.
     *
     * It takes the same permission, proof, staff and lock checks as confirm, then returns
     * the receipt confirm's own replay returns. A review that was never confirmed is not found.
     *
     * @return array{id: string, kind: string}
     */
    public function confirmed(#[\SensitiveParameter] string $token): array
    {
        $actor = $this->staff(true);
        $p = $this->reviewed($token, $actor);
        $setup = $p["kind"] !== "credit";
        $this->same($actor, true, $setup);
        return $this->transactions->run(function () use (
            $p,
            $actor,
            $setup,
        ): array {
            $id = new EntityId($p["id"]);
            if (!$setup) {
                $this->lockBill($id, $actor);
            } else {
                $this->control->records->lock();
            }
            $old =
                $this->evidence->operationEvents(new EntityId($p["operation"])) ??
                throw new RecordNotFoundException(
                    "This refund review was not confirmed.",
                );
            return $this->accepted($p, $actor, $setup, $id, $old);
        });
    }

    /**
     * Opens a refund review token sealed for this staff member.
     *
     * @return array<string,mixed>
     */
    private function reviewed(#[\SensitiveParameter] string $token, EntityId $actor): array
    {
        try {
            if (strlen($token) > 262144) {
                throw new \InvalidArgumentException();
            }
            $p = json_decode(
                $this->cipher->open($token),
                true,
                25,
                JSON_THROW_ON_ERROR,
            );
            if (
                ($p["purpose"] ?? null) !== "tuition.refund.review" ||
                $p["actor"] !== $actor->value ||
                !is_int($p["issued"]) ||
                !in_array(
                    $p["kind"],
                    ["policies", "assignments", "credit"],
                    true,
                )
            ) {
                throw new \InvalidArgumentException();
            }
        } catch (\Throwable) {
            throw new AccessDeniedException();
        }
        return $p;
    }

    /**
     * Confirms that a recorded operation is this review's own decision and returns its receipt.
     *
     * @param array<string,mixed> $p
     * @param list<\Domain\Shared\EventSourcing\StoredEvent> $old
     * @return array{id: string, kind: string}
     */
    private function accepted(
        array $p,
        EntityId $actor,
        bool $setup,
        EntityId $id,
        array $old,
    ): array {
        $d = $p["definition"];
        $stored = $old[0];
        $payload = $stored->event->payload();
        if (
            (string) $stored->event->aggregateId() !== $id->value ||
            $stored->context->actor?->value !== $actor->value ||
            $stored->context->reason !== $p["reason"] ||
            LedgerSchema::hash(
                $payload["definition"] ?? $payload["details"],
            ) !== LedgerSchema::hash($d)
        ) {
            throw new CorruptHistoryException();
        }
        $this->same($actor, true, $setup);
        return [
            "id" => $setup ? $id->value : $d["case_id"],
            "kind" => $p["kind"],
        ];
    }

    public function confirm(string $token): array
    {
        $actor = $this->staff(true);
        $p = $this->reviewed($token, $actor);
        $setup = $p["kind"] !== "credit";
        $this->same($actor, true, $setup);
        return $this->transactions->run(function () use (
            $p,
            $actor,
            $setup,
        ): array {
            $id = new EntityId($p["id"]);
            $operation = new EntityId($p["operation"]);
            $d = $p["definition"];
            $assignmentTarget = $p["kind"] === "assignments" ? new EntityId($d["scope_id"]) : null;
            if (!$setup) {
                $this->lockBill($id, $actor);
            } else {
                $this->control->records->lock();
            }
            $old = $this->evidence->operationEvents($operation);
            if ($old !== null) {
                return $this->accepted($p, $actor, $setup, $id, $old);
            }
            $this->fresh($p);
            $this->same($actor, true, $setup);
            $context = $this->commands->context(
                $actor,
                $operation,
                $p["reason"],
            );
            $targetContext = null;
            if ($setup) {
                if (
                    ($this->settings->setting($p["kind"], $id)["version"] ??
                        0) !==
                    $p["version"]
                ) {
                    throw new ConcurrentModificationException();
                }
                if ($assignmentTarget !== null) {
                    $targetContext = $this->target($d["scope"], $assignmentTarget);
                    $this->verifyAssignmentPolicy($d, $p["basis"]["policy_event_id"]);
                }
                $this->settings->publish(
                    $p["kind"],
                    $id,
                    $d,
                    $p["version"],
                    $context,
                );
            } else {
                $caseId = new EntityId($d["case_id"]);
                [, $root, $case] = $this->captured($caseId, "staff");
                $account = $this->account($id);
                if (
                    $root->playhead() !== $p["version"] ||
                    $account->playhead() !== $p["basis"]["account_position"] ||
                    LedgerSchema::hash($case) !== $p["basis"]["case_hash"]
                ) {
                    throw new ConcurrentModificationException();
                }
                $root = $this->bills->record(
                    $id,
                    $operation,
                    "refund_decided",
                    $d,
                    $p["version"],
                    $context,
                );
                $event = ($this->evidence->operationEvents($operation) ??
                    throw new CorruptHistoryException())[0]->event;
                foreach ($d["lines"] as $l) {
                    if ($l["minor"] === 0) {
                        continue;
                    }
                    $credit = \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
                        $operation,
                        $l["source_id"],
                    );
                    $account->creditCharge(
                        new EntityId($l["source_id"]),
                        $credit,
                        new Money($l["minor"], $case["currency"]),
                        $actor,
                        LedgerSchema::hash([$d, $p["reason"]]),
                        refund: new RefundCredit([
                            "bill_id" => $id->value,
                            "case_id" => $caseId->value,
                            "event_id" => (string) $event->eventId(),
                            "enrollment_id" => $case["enrollment_id"],
                            "source_id" => $l["source_id"],
                            "minor" => $l["minor"],
                        ]),
                    );
                }
                $this->accounts->save($account, $context);
                $current = $root->state()["refunds"][$caseId->value];
                $this->settings->records->case($caseId, $id, [
                    "status" => $current["status"],
                    "source_hash" => LedgerSchema::hash($current),
                ]);
            }
            $this->audit->record($actor, "tuition.refund_" . $p["kind"], $id);
            $this->fresh($p);
            $this->same($actor, true, $setup);
            if (!$setup) {
                $this->tuition->bill($id);
            } else {
                $verified = $this->evidence->operationEvents($operation);
                $setting = $this->settings->setting($p["kind"], $id);
                if (
                    count($verified ?? []) !== 1 || $setting === null ||
                    $setting['event_id'] !== (string) $verified[0]->event->eventId() ||
                    $setting['version'] !== $p['version'] + 1 ||
                    LedgerSchema::hash($setting['definition']) !== LedgerSchema::hash($d)
                ) {
                    throw new CorruptHistoryException();
                }
                if ($assignmentTarget !== null) {
                    if ($this->target($d["scope"], $assignmentTarget) !== $targetContext) {
                        throw new ConcurrentModificationException();
                    }
                    $this->verifyAssignmentPolicy($d, $p["basis"]["policy_event_id"]);
                }
            }
            return [
                "id" => $setup ? $id->value : $d["case_id"],
                "kind" => $p["kind"],
            ];
        });
    }

    private function verifyAssignmentPolicy(array $definition, ?string $event): void
    {
        $policy = null;
        if ($definition["policy_id"] !== null) {
            $policy = $this->settings->setting("policies", new EntityId($definition["policy_id"]));
        }
        if (($policy["event_id"] ?? null) !== $event) {
            throw new ConcurrentModificationException();
        }
    }
}
