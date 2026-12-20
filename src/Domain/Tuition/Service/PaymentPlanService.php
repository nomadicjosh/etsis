<?php

declare(strict_types=1);

namespace Domain\Tuition\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\Service\FinancialCommandPolicy;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\StudentAccount;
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
use Domain\Tuition\Event\AccountPaymentPlanWasRecorded;
use Domain\Tuition\Event\PaymentPlanAssignmentWasRecorded;
use Domain\Tuition\Event\PaymentPlanRequestWasRecorded;
use Domain\Tuition\Event\PaymentPlanTemplateWasRecorded;
use Domain\Tuition\ValueObject\InvoiceCharge;
use Domain\Tuition\ValueObject\PaymentPlanSchema;

use function Codefy\Framework\Helpers\trans;

final readonly class PaymentPlanService
{
    public function __construct(
        private PaymentPlanLedger $plans,
        private TuitionLedger $bills,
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
    public function templates(?EntityId $after = null): array
    {
        $actor = $this->staff();
        return $this->transactions->run(function () use ($after, $actor): array {
            $rows = $this->plans->records->templates($after);
            $this->audit->record($actor, 'tuition.payment_plan_templates_read', $actor);
            $this->same($actor);
            if ($this->plans->records->templates($after) !== $rows) {
                throw new ConcurrentModificationException();
            }
            $items = [];
            foreach ($rows as $row) {
                $items[] = $this->template(new EntityId($row['id']));
            }
            return [
                'after' => $after?->value,
                'items' => array_slice($items, 0, 20),
                'next_after' => count($rows) > 20 ? $rows[19]['id'] : null,
            ];
        });
    }
    public function template(EntityId $id): array
    {
        $actor = $this->staff();
        $r =
        $this->plans->setting("templates", $id) ??
        throw new RecordNotFoundException();
        $this->same($actor);
        return $r;
    }
    public function assignment(EntityId $schedule): array
    {
        $actor = $this->staff();
        $r =
        $this->bills->setting("schedules", $schedule) ??
        throw new RecordNotFoundException();
        $a = $this->plans->setting(
            "assignments",
            PaymentPlanLedger::assignmentId($schedule),
        );
        $this->same($actor);
        return [
            "schedule_id" => $schedule->value,
            "label" => $r["definition"]["name"],
            "record" => $a,
        ];
    }

    public function settingReceipt(EntityId $operation, ?EntityId $schedule = null): ?array
    {
        $actor = $this->staff(true, true);
        return $this->transactions->run(function () use ($operation, $schedule, $actor): ?array {
            $this->control->records->lock();
            $this->same($actor, true, true);
            $events = $this->evidence->operationEvents($operation);
            $stored = $events[0] ?? null;
            if ($stored === null || $stored->context->actor?->value !== $actor->value) {
                return null;
            }
            $kind = $schedule === null ? 'templates' : 'assignments';
            $event = $stored->event;
            if (
                $schedule === null ? !$event instanceof PaymentPlanTemplateWasRecorded
                    : !$event instanceof PaymentPlanAssignmentWasRecorded
            ) {
                return null;
            }
            $id = new EntityId((string) $event->aggregateId());
            $payload = $event->payload();
            $definition = $payload['definition'];
            if (
                $schedule !== null && ($definition['schedule_id'] !== $schedule->value ||
                    PaymentPlanLedger::assignmentId($schedule)->value !== $id->value)
            ) {
                return null;
            }
            if (
                count($events) !== 1 || $stored->operation?->value !== $operation->value ||
                $payload['operation_id'] !== $operation->value ||
                $stored->context->correlation?->value !== $operation->value || $stored->context->origin !== 'command' ||
                $stored->context->reason === null ||
                $payload['intent'] !== LedgerSchema::hash([$definition, $stored->context->reason])
            ) {
                throw new CorruptHistoryException();
            }
            $current = $this->plans->setting($kind, $id) ?? throw new CorruptHistoryException();
            $this->audit->record($actor, 'tuition.payment_plan_setting_receipt_read', $id);
            $this->same($actor, true, true);
            $verified = $this->evidence->operationEvents($operation);
            if (
                count($verified ?? []) !== 1 ||
                (string) $verified[0]->event->eventId() !== (string) $event->eventId() ||
                $this->plans->setting($kind, $id) !== $current || $current['version'] < $event->playhead()
            ) {
                throw new CorruptHistoryException();
            }
            return ['kind' => $kind, 'id' => $id->value, 'schedule_id' => $schedule?->value,
                'operation_id' => $operation->value, 'version' => $event->playhead(),
                'recorded_at' => $stored->recordedAt->format(DATE_ATOM), 'definition' => $definition,
                'current' => $current];
        });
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
        $p = [
            "purpose" => "payment.plan.review",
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
            'operation_id' => $p['operation'],
            "definition" => $definition,
            "reason" => $reason,
            "review_token" => $this->cipher->seal(
                json_encode($p, JSON_THROW_ON_ERROR),
            ),
        ];
    }
    public function reviewTemplate(
        ?EntityId $id,
        int $version,
        array $definition,
        string $reason,
    ): array {
        $actor = $this->staff(true, true);
        $id ??= EntityId::generate();
        PaymentPlanSchema::template($definition);
        if (
            ($this->plans->setting("templates", $id)["version"] ?? 0) !==
            $version
        ) {
            throw new ConcurrentModificationException();
        }
        $this->same($actor, true, true);
        return $this->review(
            "templates",
            $id,
            $version,
            $definition,
            $reason,
            $actor,
        );
    }
    public function reviewAssignment(
        EntityId $schedule,
        ?EntityId $template,
        int $version,
        string $reason,
    ): array {
        $actor = $this->staff(true, true);
        $this->assignment($schedule);
        $id = PaymentPlanLedger::assignmentId($schedule);
        if (
            ($this->plans->setting("assignments", $id)["version"] ?? 0) !==
            $version
        ) {
            throw new ConcurrentModificationException();
        }
        $source = $template === null ? null : $this->template($template);
        $tuition = $this->bills->setting("schedules", $schedule);
        if (
            $source !== null &&
            $source["definition"]["currency"] !==
                $tuition["definition"]["currency"]
        ) {
            throw new \InvalidArgumentException(
                "Use the tuition schedule currency for its payment plan.",
            );
        }
        $this->same($actor, true, true);
        return $this->review(
            "assignments",
            $id,
            $version,
            [
                "schedule_id" => $schedule->value,
                "template_id" => $template?->value,
            ],
            $reason,
            $actor,
            [
                "template_event_id" => $source["event_id"] ?? null,
                "schedule_event_id" => $tuition["event_id"],
            ],
        );
    }

    /** Owner scope never falls back to a staff privilege. Read before loading private account data. */
    private function scope(
        EntityId $bill,
        string $mode,
        ?\Domain\Shared\EventSourcing\HistoryReadBudget $budget = null,
    ): array {
        if (!in_array($mode, ["staff", "owner"], true)) {
            throw new AccessDeniedException();
        }
        $actor =
        $mode === "owner"
        ? $this->access->authenticatedUserId()
        : $this->staff();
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
        $root = $this->bills->bill($bill, $budget);
        $accountRow = $this->bills->records->account(
            $student->id,
            new EntityId($row["term_id"]),
        );
        $account =
        $accountRow === null
        ? null
        : $this->accounts->get(new AccountId($accountRow["id"]));
        if (
            $account !== null &&
            ($account->studentId()->value !== $student->id->value ||
                $account->termId()->value !== $row["term_id"] ||
                $account->balance()->currency !== $row["currency"])
        ) {
            throw new CorruptHistoryException();
        }
        $plan =
        $account === null
        ? null
        : $this->plans->setting(
            "plans",
            new EntityId((string) $account->aggregateId()),
        );
        if ($plan !== null && $plan["definition"]["bill_id"] !== $bill->value) {
            throw new CorruptHistoryException();
        }
        $request =
        $account === null
        ? null
        : $this->plans->setting(
            "requests",
            new EntityId((string) $account->aggregateId()),
        );
        if (
            $request !== null &&
            $request["definition"]["bill_id"] !== $bill->value
        ) {
            throw new CorruptHistoryException();
        }
        return [
            "actor" => $actor,
            "student" => $student,
            "person" => $person,
            "root" => $root,
            "account" => $account,
            "plan" => $plan,
            "row" => $row,
            "request" => $request,
        ];
    }
    private function lockBill(EntityId $bill, EntityId $actor): array
    {
        $s = $this->scope($bill, "staff");
        $this->registrations->lockPerson($s["student"]->personId);
        $this->registrations->lockStudent($s["student"]->id);
        $this->control->records->lock();
        $this->same($actor, true);
        return $this->scope($bill, "staff");
    }
    private function currentCharge(
        StudentAccount $account,
        string $source,
    ): array {
        $seen = [];
        do {
            if (isset($seen[$source]) || count($seen) >= 25) {
                throw new CorruptHistoryException();
            }
            $seen[$source] = true;
            $entry =
            $account->entry(new EntityId($source)) ??
            throw new CorruptHistoryException();
            if (
                $entry["type"] !== "charge" ||
                $entry["currency"] !== $account->balance()->currency
            ) {
                throw new CorruptHistoryException();
            }
            $source = $entry["corrected_by_operation_id"] ?? null;
        } while ($source !== null);
        return $entry;
    }
    private function eligible(
        array $scope,
        array $template,
        ?array $only = null,
    ): array {
        $account =
        $scope["account"] ??
        throw new \DomainException(
            "Issue a nonzero invoice before arranging installments.",
        );
        if ($template["currency"] !== $account->balance()->currency) {
            throw new \InvalidArgumentException("Use the account currency.");
        }
        $lines = [];
        $seen = [];
        foreach ($scope["root"]->state()["invoices"] as $invoice) {
            if (
                $invoice["account_id"] !== null &&
                $invoice["account_id"] !== (string) $account->aggregateId()
            ) {
                throw new CorruptHistoryException();
            }
            foreach ($invoice["lines"] as $line) {
                if (
                    $line["minor"] === 0 ||
                    !in_array($line["source"], $template["sources"], true)
                ) {
                    continue;
                }
                $original = InvoiceCharge::operation(
                    $invoice["invoice_id"],
                    $line,
                );
                if (
                    $only !== null &&
                    !in_array($original->value, $only, true)
                ) {
                    continue;
                }
                $entry = $this->currentCharge($account, $original->value);
                $minor = $entry["reversed"]
                ? 0
                : $entry["remaining_charge_minor"];
                if ($minor < 1) {
                    continue;
                }
                if (isset($seen[$entry["operation_id"]])) {
                    throw new CorruptHistoryException();
                }
                $seen[$entry["operation_id"]] = true;
                // Retain the invoice root so later corrections can be followed without guessing a new invoice.
                $lines[] = [
                    "source_id" => $original->value,
                    "invoice_id" => $invoice["invoice_id"],
                    "name" => $line["name"],
                    "minor" => $minor,
                ];
                if (count($lines) > 100) {
                    throw new \DomainException(
                        "Review no more than one hundred eligible invoice charges.",
                    );
                }
            }
        }
        return [
            "sources" => $lines,
            "remaining_minor" => min(
                array_sum(array_column($lines, "minor")),
                max(0, $account->balance()->minor),
            ),
        ];
    }
    private function selected(
        array $scope,
        string $selection,
        ?EntityId $template,
    ): array {
        $assignment = null;
        if ($selection === "retained") {
            $chosen =
            $scope["plan"]["definition"]["template"] ??
            throw new \DomainException("Choose a payment-plan template.");
            $source = $this->evidence->recordedEvent(
                new EntityId($chosen["event_id"]),
            );
            if (
                !(
                    $source->event instanceof
                    \Domain\Tuition\Event\PaymentPlanTemplateWasRecorded
                ) ||
                (string) $source->event->aggregateId() !== $chosen["id"] ||
                LedgerSchema::hash($source->event->payload()["definition"]) !==
                    LedgerSchema::hash($chosen["definition"])
            ) {
                throw new CorruptHistoryException();
            }
        } elseif ($selection === "default") {
            $schedule = new EntityId(
                $scope["root"]->state()["snapshot"]["schedule_id"],
            );
            $a = $this->plans->setting(
                "assignments",
                PaymentPlanLedger::assignmentId($schedule),
            );
            if (($a["definition"]["template_id"] ?? null) === null) {
                throw new \DomainException(
                    "Select a template or set a schedule default first.",
                );
            }
            $assignment = $a["event_id"];
            $chosen = $this->template(
                new EntityId($a["definition"]["template_id"]),
            );
            unset($chosen["version"]);
        } elseif ($selection === "template" && $template !== null) {
            $chosen = $this->template($template);
            unset($chosen["version"]);
        } else {
            throw new \InvalidArgumentException(
                "Choose the retained plan, schedule default or an explicit template.",
            );
        }
        if ($selection !== "template" && $template !== null) {
            throw new \InvalidArgumentException();
        }
        return ["template" => $chosen, "assignment_event_id" => $assignment];
    }
    private function draft(
        EntityId $bill,
        array $scope,
        string $selection,
        ?EntityId $template,
    ): array {
        $selected = $this->selected($scope, $selection, $template);
        $eligible = $this->eligible(
            $scope,
            $selected["template"]["definition"],
        );
        if ($eligible["remaining_minor"] < 1) {
            throw new \DomainException(
                "There is no outstanding eligible invoiced balance.",
            );
        }
        new Money($eligible["remaining_minor"], $scope["row"]["currency"]);
        return [
            "status" => "active",
            "bill_id" => $bill->value,
            "account_id" => (string) $scope["account"]->aggregateId(),
            "currency" => $scope["row"]["currency"],
        ] +
        $selected +
        $eligible + [
                "account_position" => $scope["account"]->playhead(),
                "bill_version" => $scope["root"]->playhead(),
                "balance_minor" => $scope["account"]->balance()->minor,
                "installments" => [],
                "supersedes" => $scope["plan"]["event_id"] ?? null,
            ];
    }
    public function quote(
        EntityId $bill,
        string $selection,
        ?EntityId $template,
    ): array {
        $actor = $this->staff(true);
        $s = $this->scope($bill, "staff");
        $d = $this->draft($bill, $s, $selection, $template);
        $anchor = $this->registrations
            ->term(new EntityId($s["row"]["term_id"]))
            ->dates->start->format("Y-m-d");
        $d["installments"] = PaymentPlanSchema::distribute(
            $d["template"]["definition"],
            $anchor,
            $d["remaining_minor"],
        );
        $this->same($actor, true);
        return ["version" => $s["plan"]["version"] ?? 0, "definition" => $d];
    }
    public function reviewPlan(
        EntityId $bill,
        int $version,
        string $selection,
        ?EntityId $template,
        array $installments,
        string $reason,
        ?EntityId $request = null,
    ): array {
        $actor = $this->staff(true);
        return $this->transactions->run(function () use (
            $bill,
            $version,
            $selection,
            $template,
            $installments,
            $reason,
            $request,
            $actor,
        ): array {
            $s = $this->lockBill($bill, $actor);
            if (($s["plan"]["version"] ?? 0) !== $version) {
                throw new ConcurrentModificationException();
            }
            if (
                $request === null &&
                ($s["request"]["definition"]["status"] ?? null) === "pending"
            ) {
                throw new \DomainException(
                    "Review the pending student request when accepting this arrangement.",
                );
            }
            $d = $this->draft($bill, $s, $selection, $template);
            $d["installments"] = $installments;
            PaymentPlanSchema::plan($d);
            foreach ($installments as $i) {
                if (
                    $i["due_on"] < $this->clock->now()->format("Y-m-d") ||
                    $i["due_on"] >
                        $this->clock
                            ->now()
                            ->modify("+3650 days")
                            ->format("Y-m-d")
                ) {
                    throw new \InvalidArgumentException(
                        "Choose current or future installment dates for this new arrangement.",
                    );
                }
            }
            $this->same($actor, true);
            return $this->review(
                "plans",
                new EntityId($d["account_id"]),
                $version,
                $d,
                $reason,
                $actor,
                [
                    "selection" => $selection,
                    "template_id" => $template?->value,
                    "request" =>
                        $request === null
                            ? null
                            : $this->pendingRequest($s, $request),
                ],
            );
        });
    }
    public function reviewCancel(
        EntityId $bill,
        int $version,
        string $reason,
    ): array {
        $actor = $this->staff(true);
        return $this->transactions->run(function () use (
            $bill,
            $version,
            $reason,
            $actor,
        ): array {
            $s = $this->lockBill($bill, $actor);
            $current = $s["plan"] ?? throw new RecordNotFoundException();
            if (
                $current["version"] !== $version ||
                $current["definition"]["status"] !== "active"
            ) {
                throw new ConcurrentModificationException();
            }
            $d = $current["definition"];
            $d["status"] = "cancelled";
            $d["supersedes"] = $current["event_id"];
            return $this->review(
                "cancel",
                new EntityId($d["account_id"]),
                $version,
                $d,
                $reason,
                $actor,
                [
                    "account_position" => $s["account"]->playhead(),
                    "bill_version" => $s["root"]->playhead(),
                ],
            );
        });
    }
    private function verifySources(array $p, bool $accepted = false): void
    {
        $d = $p["definition"];
        $kind = $p["kind"];
        if ($kind === "decline") {
            $s = $this->scope(new EntityId($d["bill_id"]), "staff");
            if (
                $s["account"]->playhead() !== $p["basis"]["account_position"] ||
                (!$accepted &&
                    LedgerSchema::hash($s["request"]) !==
                        $p["basis"]["request_hash"]) ||
                ($accepted &&
                    LedgerSchema::hash($s["request"]["definition"]) !==
                        LedgerSchema::hash($d))
            ) {
                throw new ConcurrentModificationException();
            }
        } elseif ($kind === "assignments") {
            $a = $this->assignment(new EntityId($d["schedule_id"]));
            $schedule = $this->bills->setting(
                "schedules",
                new EntityId($d["schedule_id"]),
            );
            $template =
            $d["template_id"] === null
            ? null
            : $this->template(new EntityId($d["template_id"]));
            if (
                ($template["event_id"] ?? null) !==
                    $p["basis"]["template_event_id"] ||
                $schedule["event_id"] !== $p["basis"]["schedule_event_id"]
            ) {
                throw new ConcurrentModificationException();
            }
        } elseif (in_array($kind, ["plans", "cancel"], true)) {
            $s = $this->scope(new EntityId($d["bill_id"]), "staff");
            if ($kind === "cancel") {
                if (
                    $s["account"]->playhead() !==
                        $p["basis"]["account_position"] ||
                    $s["root"]->playhead() !== $p["basis"]["bill_version"]
                ) {
                    throw new ConcurrentModificationException();
                }
            } else {
                $request = $p["basis"]["request"] ?? null;
                if ($request !== null) {
                    $r = $s["request"];
                    if (
                        !$accepted &&
                        LedgerSchema::hash($r) !== LedgerSchema::hash($request)
                    ) {
                        throw new ConcurrentModificationException();
                    }
                    if (
                        $accepted &&
                        ($r["definition"]["status"] !== "accepted" ||
                            $r["definition"]["request_id"] !==
                                $request["definition"]["request_id"] ||
                            $r["definition"]["plan_event_id"] !==
                                $s["plan"]["event_id"])
                    ) {
                        throw new ConcurrentModificationException();
                    }
                }
                $current = $this->draft(
                    new EntityId($d["bill_id"]),
                    $s,
                    $p["basis"]["selection"],
                    $p["basis"]["template_id"] === null
                        ? null
                        : new EntityId($p["basis"]["template_id"]),
                );
                // The saved plan can advance during confirmation; only its publication is expected to change.
                unset($current["supersedes"]);
                $expected = $d;
                unset($expected["supersedes"]);
                $current["installments"] = $d["installments"];
                if (
                    LedgerSchema::hash($current) !==
                    LedgerSchema::hash($expected)
                ) {
                    throw new ConcurrentModificationException();
                }
                foreach ($d["installments"] as $i) {
                    if (
                        $i["due_on"] < $this->clock->now()->format("Y-m-d") ||
                        $i["due_on"] >
                            $this->clock
                                ->now()
                                ->modify("+3650 days")
                                ->format("Y-m-d")
                    ) {
                        throw new ConcurrentModificationException();
                    }
                }
            }
        }
    }
    private function fresh(array $p): void
    {
        $age = $this->clock->now()->getTimestamp() - $p["issued"];
        if ($age < 0 || $age >= 1200) {
            throw new ConcurrentModificationException();
        }
    }
    public function confirm(string $token): array
    {
        $actor = $this->staff(true);
        $p = $this->reviewed($token, $actor);
        $setup = in_array($p["kind"], ["templates", "assignments"], true);
        $this->same($actor, true, $setup);
        return $this->transactions->run(function () use (
            $p,
            $actor,
            $setup,
        ): array {
            $id = new EntityId($p["id"]);
            $kind = match ($p["kind"]) {
                "cancel" => "plans",
                "decline" => "requests",
                default => $p["kind"],
            };
            $d = $p["definition"];
            $operation = new EntityId($p["operation"]);
            if ($setup) {
                $this->control->records->lock();
            } else {
                $this->lockBill(new EntityId($d["bill_id"]), $actor);
            }
            $old = $this->evidence->operationEvents($operation);
            if ($old !== null) {
                return $this->accepted($p, $actor, $setup, $id, $kind, $d, $operation, $old);
            }
            $this->fresh($p);
            $this->same($actor, true, $setup);
            $current = $this->plans->setting($kind, $id);
            if (
                ($current["version"] ?? 0) !== $p["version"] ||
                ($kind === "plans" &&
                    $d["supersedes"] !== ($current["event_id"] ?? null))
            ) {
                throw new ConcurrentModificationException();
            }
            $this->verifySources($p);
            $this->plans->publish(
                $kind,
                $id,
                $d,
                $p["version"],
                $this->commands->context($actor, $operation, $p["reason"]),
            );
            if (
                $p["kind"] === "plans" &&
                ($p["basis"]["request"] ?? null) !== null
            ) {
                $r = $p["basis"]["request"];
                $definition = $r["definition"];
                $definition["status"] = "accepted";
                $definition["plan_event_id"] = $this->plans->setting(
                    "plans",
                    $id,
                )["event_id"];
                $child = \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
                    $operation,
                    "payment-plan-request-acceptance",
                );
                $this->plans->publish(
                    "requests",
                    $id,
                    $definition,
                    $r["version"],
                    $this->commands->context($actor, $child, $p["reason"]),
                );
            }
            $this->audit->record(
                $actor,
                "tuition.payment_plan_" . $p["kind"],
                $id,
            );
            $this->fresh($p);
            $this->same($actor, true, $setup);
            $this->verifySources($p, true);
            if ($setup) {
                $verified = $this->evidence->operationEvents($operation);
                $setting = $this->plans->setting($kind, $id);
                if (
                    count($verified ?? []) !== 1 || $setting === null ||
                    $setting['event_id'] !== (string) $verified[0]->event->eventId() ||
                    $setting['version'] !== $p['version'] + 1 ||
                    LedgerSchema::hash($setting['definition']) !== LedgerSchema::hash($d)
                ) {
                    throw new CorruptHistoryException();
                }
            }
            return [
                "id" => $id->value,
                "kind" => $p["kind"],
                "bill_id" => $d["bill_id"] ?? null,
            ];
        });
    }

    /** The sealed review a confirmation presents, opened for the same staff member who issued it. */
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
                ($p["purpose"] ?? null) !== "payment.plan.review" ||
                $p["actor"] !== $actor->value ||
                !is_int($p["issued"]) ||
                !is_int($p["version"]) ||
                !in_array(
                    $p["kind"],
                    ["templates", "assignments", "plans", "cancel", "decline"],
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
     * The original result of an operation already recorded from this review, verified against its stored events.
     *
     * @param list<\Domain\Shared\EventSourcing\StoredEvent> $old
     */
    private function accepted(
        array $p,
        EntityId $actor,
        bool $setup,
        EntityId $id,
        string $kind,
        array $d,
        EntityId $operation,
        array $old,
    ): array {
        $stored = $old[0];
        $payload = $stored->event->payload();
        if (
            (string) $stored->event->aggregateId() !== $id->value ||
            $stored->context->actor?->value !== $actor->value ||
            $stored->context->reason !== $p["reason"] ||
            LedgerSchema::hash($payload["definition"] ?? []) !==
                LedgerSchema::hash($d) ||
            $payload["operation_id"] !== $operation->value
        ) {
            throw new CorruptHistoryException();
        }
        $this->plans->setting($kind, $id);
        if (
            $p["kind"] === "plans" &&
            ($p["basis"]["request"] ?? null) !== null
        ) {
            $child = \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
                $operation,
                "payment-plan-request-acceptance",
            );
            $accepted = ($this->evidence->operationEvents($child) ??
                throw new CorruptHistoryException())[0];
            $request = $p["basis"]["request"]["definition"];
            $request["status"] = "accepted";
            $request[
            "plan_event_id"
            ] = (string) $stored->event->eventId();
            if (
                !(
                    $accepted->event instanceof
                    \Domain\Tuition\Event\PaymentPlanRequestWasRecorded
                ) ||
                $accepted->context->actor?->value !== $actor->value ||
                LedgerSchema::hash(
                    $accepted->event->payload()["definition"],
                ) !== LedgerSchema::hash($request)
            ) {
                throw new CorruptHistoryException();
            }
        }
        $this->same($actor, true, $setup);
        return [
            "id" => $id->value,
            "kind" => $p["kind"],
            "bill_id" => $d["bill_id"] ?? null,
        ];
    }

    /**
     * The result an accepted review returned, read back under the confirmation's locks and replay checks.
     * It records nothing; a review that was never confirmed is not found.
     */
    public function confirmed(#[\SensitiveParameter] string $token): array
    {
        $actor = $this->staff(true);
        $p = $this->reviewed($token, $actor);
        $setup = in_array($p["kind"], ["templates", "assignments"], true);
        $this->same($actor, true, $setup);
        return $this->transactions->run(function () use ($p, $actor, $setup): array {
            $id = new EntityId($p["id"]);
            $kind = match ($p["kind"]) {
                "cancel" => "plans",
                "decline" => "requests",
                default => $p["kind"],
            };
            $d = $p["definition"];
            $operation = new EntityId($p["operation"]);
            if ($setup) {
                $this->control->records->lock();
            } else {
                $this->lockBill(new EntityId($d["bill_id"]), $actor);
            }
            $old = $this->evidence->operationEvents($operation);
            if ($old === null) {
                throw new RecordNotFoundException(trans('This payment plan review has not been confirmed.'));
            }
            return $this->accepted($p, $actor, $setup, $id, $kind, $d, $operation, $old);
        });
    }

    private function pendingRequest(array $scope, EntityId $request): array
    {
        $r = $scope["request"] ?? throw new RecordNotFoundException();
        if (
            $r["definition"]["request_id"] !== $request->value ||
            $r["definition"]["status"] !== "pending"
        ) {
            throw new ConcurrentModificationException(
                "This payment-plan request has already been reviewed.",
            );
        }
        return $r;
    }
    public function requests(?EntityId $after = null): array
    {
        $actor = $this->staff();
        return $this->transactions->run(function () use ($after, $actor): array {
            $rows = $this->plans->records->requests($after);
            $this->audit->record($actor, 'tuition.payment_plan_requests_read', $actor);
            $this->same($actor);
            if ($this->plans->records->requests($after) !== $rows) {
                throw new ConcurrentModificationException();
            }
            $items = $this->requestItems($rows);
            $this->same($actor);
            return [
                'after' => $after?->value,
                'items' => array_slice($items, 0, 20),
                'next_after' => count($rows) > 20 ? $rows[19]['id'] : null,
            ];
        });
    }

    private function requestItems(array $rows): array
    {
        $items = [];
        $budget = new \Domain\Shared\EventSourcing\HistoryReadBudget(
            maximumEvents: 2000,
            maximumBytes: 8388608,
        );
        foreach ($rows as $row) {
            $bill = new EntityId($row["bill_id"]);
            $scope = $this->scope($bill, "staff", $budget);
            if (
                ($scope["request"]["id"] ?? null) !== $row["id"] ||
                ($scope["request"]["definition"]["status"] ?? null) !== "pending"
            ) {
                throw new CorruptHistoryException();
            }
            $items[] = [
                "account_id" => $row["id"],
                "request_id" => $scope["request"]["definition"]["request_id"],
                "bill_id" => $bill->value,
                'student_id' => $scope['student']->id->value,
                'term_id' => $scope['row']['term_id'],
                'currency' => $scope['row']['currency'],
                "student_label" =>
                    $scope["person"]->givenName .
                    " " .
                    $scope["person"]->familyName,
                "term_label" => $this->bills->records->termLabel(
                    new EntityId($scope["row"]["term_id"]),
                ),
                "installment_count" =>
                    $scope["request"]["definition"]["installment_count"],
                "first_due_on" =>
                    $scope["request"]["definition"]["first_due_on"],
            ];
        }
        return $items;
    }
    public function submitRequest(
        EntityId $bill,
        EntityId $operation,
        int $version,
        int $count,
        string $first,
        string $note,
    ): array {
        $scope = $this->scope($bill, "owner");
        $actor = $scope["actor"];
        return $this->transactions->run(function () use (
            $bill,
            $operation,
            $version,
            $count,
            $first,
            $note,
            $actor,
            $scope,
        ): array {
            $this->registrations->lockPerson($scope["student"]->personId);
            $this->registrations->lockStudent($scope["student"]->id);
            $this->control->records->lock();
            $s = $this->scope($bill, "owner");
            if (
                $s["actor"]->value !== $actor->value ||
                $s["account"] === null
            ) {
                throw new AccessDeniedException();
            }
            $d = [
                "bill_id" => $bill->value,
                "account_id" => (string) $s["account"]->aggregateId(),
                "request_id" => $operation->value,
                "status" => "pending",
                "installment_count" => $count,
                "first_due_on" => $first,
                "note" => trim($note),
                "decision_note" => "",
                "plan_event_id" => null,
            ];
            PaymentPlanSchema::request($d);
            $old = $this->evidence->operationEvents($operation);
            if ($old !== null) {
                if (
                    !(
                        $old[0]->event instanceof
                        \Domain\Tuition\Event\PaymentPlanRequestWasRecorded
                    ) ||
                    $old[0]->context->actor?->value !== $actor->value ||
                    LedgerSchema::hash(
                        $old[0]->event->payload()["definition"],
                    ) !== LedgerSchema::hash($d)
                ) {
                    throw new ConcurrentModificationException();
                }
                return ["status" => "submitted"];
            }
            if (
                ($s["request"]["version"] ?? 0) !== $version ||
                ($s["request"]["definition"]["status"] ?? null) === "pending" ||
                $s["account"]->balance()->minor < 1 ||
                $s["root"]->state()["invoices"] === []
            ) {
                throw new ConcurrentModificationException();
            }
            if (
                $first < $this->clock->now()->format("Y-m-d") ||
                $first >
                    $this->clock->now()->modify("+3650 days")->format("Y-m-d")
            ) {
                throw new \InvalidArgumentException(
                    "Choose a current or future preferred installment date within ten years.",
                );
            }
            $this->plans->publish(
                "requests",
                new EntityId($d["account_id"]),
                $d,
                $version,
                $this->commands->context(
                    $actor,
                    $operation,
                    "Payment-plan request submitted.",
                ),
            );
            $this->audit->record(
                $actor,
                "tuition.payment_plan_requested",
                new EntityId($d["account_id"]),
            );
            $final = $this->scope($bill, "owner");
            if (
                $final["actor"]->value !== $actor->value ||
                $final["account"]->playhead() !== $s["account"]->playhead() ||
                $final["root"]->playhead() !== $s["root"]->playhead()
            ) {
                throw new ConcurrentModificationException();
            }
            return ["status" => "submitted"];
        });
    }
    public function reviewDecline(
        EntityId $bill,
        EntityId $request,
        int $version,
        string $reason,
    ): array {
        $actor = $this->staff(true);
        $reason = $this->commands->reason($reason);
        return $this->transactions->run(function () use (
            $bill,
            $request,
            $version,
            $reason,
            $actor,
        ): array {
            $s = $this->lockBill($bill, $actor);
            $r = $this->pendingRequest($s, $request);
            if ($r["version"] !== $version) {
                throw new ConcurrentModificationException();
            }
            $d = $r["definition"];
            $d["status"] = "declined";
            $d["decision_note"] = $reason;
            return $this->review(
                "decline",
                new EntityId($d["account_id"]),
                $version,
                $d,
                $reason,
                $actor,
                [
                    "account_position" => $s["account"]->playhead(),
                    "request_hash" => LedgerSchema::hash($r),
                ],
            );
        });
    }

    public function receipt(
        EntityId $bill,
        EntityId $operation,
        string $mode,
        ?array $expected = null,
    ): ?array {
        $owner = $mode === 'owner';
        $actor = $owner ? $this->access->authenticatedUserId() : $this->staff(true);
        return $this->transactions->run(function () use ($bill, $operation, $mode, $owner, $actor, $expected): ?array {
            $scope = $this->scope($bill, $mode);
            if ($scope['actor']->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            if ($scope['account'] === null) {
                return null;
            }
            $account = (string) $scope['account']->aggregateId();
            $events = $this->evidence->operationEvents($operation);
            $stored = $events[0] ?? null;
            if (
                $stored === null || count($events) !== 1 || $stored->context->actor?->value !== $actor->value
                || (string) $stored->event->aggregateId() !== $account
                || (!$stored->event instanceof PaymentPlanRequestWasRecorded
                    && !$stored->event instanceof AccountPaymentPlanWasRecorded)
            ) {
                return null;
            }
            $payload = $stored->event->payload();
            $d = $payload['definition'];
            if ($d['bill_id'] !== $bill->value) {
                return null;
            }
            if (
                $stored->operation?->value !== $operation->value || $payload['operation_id'] !== $operation->value
                || $stored->context->correlation?->value !== $operation->value || $stored->context->origin !== 'command'
                || $stored->context->reason === null || $d['account_id'] !== $account
                || $payload['intent'] !== LedgerSchema::hash([$d, $stored->context->reason])
            ) {
                throw new CorruptHistoryException();
            }
            if ($stored->event instanceof PaymentPlanRequestWasRecorded) {
                if ($d['status'] !== ($owner ? 'pending' : 'declined')) {
                    return null;
                }
                if ($owner && $d['request_id'] !== $operation->value) {
                    throw new CorruptHistoryException();
                }
                if (
                    $expected !== null && (
                        $expected['installment_count'] !== $d['installment_count']
                        || $expected['first_due_on'] !== $d['first_due_on'] || trim($expected['note']) !== $d['note']
                        || $expected['version'] + 1 !== $stored->event->playhead()
                    )
                ) {
                    return null;
                }
                $detail = [
                    'action' => $owner ? 'submitted' : 'declined',
                    'request_id' => $d['request_id'],
                    'installment_count' => $d['installment_count'],
                    'first_due_on' => $d['first_due_on'],
                ];
            } else {
                if ($owner || $d['currency'] !== $scope['row']['currency']) {
                    return null;
                }
                $detail = [
                    'action' => $d['status'],
                    'name' => $d['template']['definition']['name'],
                    'scheduled_minor' => $d['remaining_minor'],
                    'installments' => $d['installments'],
                ];
            }
            $this->audit->record($actor, 'tuition.payment_plan_receipt_read', $bill);
            if ($owner) {
                $student = $this->admissions->student($scope['student']->id);
                if (
                    $this->access->authenticatedUserId()->value !== $actor->value
                    || $this->admissions->person($student->personId)->ownerUserId?->value !== $actor->value
                ) {
                    throw new AccessDeniedException();
                }
            } else {
                $this->same($actor, true);
                $detail['student_id'] = $scope['student']->id->value;
                $detail['term_id'] = $scope['row']['term_id'];
            }
            $current = $this->bills->records->find('bills', $bill);
            $currentAccount = $this->bills->records->account(
                $scope['student']->id,
                new EntityId($scope['row']['term_id']),
            );
            if (
                ($current['student_id'] ?? null) !== $scope['student']->id->value
                || ($current['term_id'] ?? null) !== $scope['row']['term_id']
                || ($current['currency'] ?? null) !== $scope['row']['currency']
                || ($currentAccount['id'] ?? null) !== $account
            ) {
                throw new CorruptHistoryException();
            }
            $verified = $this->evidence->operationEvents($operation);
            if (
                $verified === null || count($verified) !== 1
                || (string) $verified[0]->event->eventId() !== (string) $stored->event->eventId()
            ) {
                throw new CorruptHistoryException();
            }
            return [
                'bill_id' => $bill->value,
                'operation_id' => $operation->value,
                'recorded_at' => $stored->recordedAt->format(DATE_ATOM),
                'currency' => $scope['row']['currency'],
            ] + $detail;
        });
    }

    public function show(EntityId $bill, string $mode = "staff"): array
    {
        $s = $this->scope($bill, $mode);
        $saved = $s["plan"];
        $plan = null;
        if ($saved !== null) {
            $d = $saved["definition"];
            $live = $this->eligible(
                $s,
                $d["template"]["definition"],
                array_column($d["sources"], "source_id"),
            );
            $covered = max(0, $d["remaining_minor"] - $live["remaining_minor"]);
            $rows = [];
            foreach ($d["installments"] as $row) {
                $part = min($covered, $row["minor"]);
                $covered -= $part;
                $rows[] = $row + [
                    "covered_minor" => $part,
                    "outstanding_minor" => $row["minor"] - $part,
                    "status" =>
                        $part === $row["minor"]
                            ? "covered"
                            : ($row["due_on"] <
                            $this->clock->now()->format("Y-m-d")
                                ? "overdue"
                                : ($row["due_on"] ===
                                $this->clock->now()->format("Y-m-d")
                                    ? "due"
                                    : "upcoming")),
                ];
            }
            $all = $this->eligible($s, $d["template"]["definition"]);
            $plan = [
                "status" =>
                    $d["status"] === "cancelled"
                        ? "cancelled"
                        : ($live["remaining_minor"] === 0
                            ? "satisfied"
                            : "active"),
                "name" => $d["template"]["definition"]["name"],
                "scheduled_minor" => $d["remaining_minor"],
                "current_minor" => $live["remaining_minor"],
                "outside_plan_minor" => max(
                    0,
                    $all["remaining_minor"] - $live["remaining_minor"],
                ),
                "unscheduled_minor" => max(
                    0,
                    $live["remaining_minor"] - $d["remaining_minor"],
                ),
                "installments" => $rows,
                "sources" => array_map(
                    static fn(array $l): array => array_intersect_key(
                        $l,
                        array_flip(["invoice_id", "name", "minor"]),
                    ),
                    $d["sources"],
                ),
            ];
        }
        $result = [
            "bill_id" => $bill->value,
            "version" => $saved["version"] ?? 0,
            "currency" => $s["row"]["currency"],
            "student_label" =>
                $s["person"]->institutionalId->value .
                " · " .
                $s["person"]->givenName .
                " " .
                $s["person"]->familyName,
            "term_label" => $this->bills->records->termLabel(
                new EntityId($s["row"]["term_id"]),
            ),
            "plan" => $plan,
            "request" =>
                $s["request"] === null
                    ? null
                    : ["version" => $s["request"]["version"]] +
                        array_intersect_key(
                            $s["request"]["definition"],
                            array_flip([
                                "request_id",
                                "status",
                                "installment_count",
                                "first_due_on",
                                "note",
                                "decision_note",
                            ]),
                        ),
            "today" => $this->clock->now()->format("Y-m-d"),
            "can_request" =>
                $s["account"] !== null &&
                $s["account"]->balance()->minor > 0 &&
                $s["root"]->state()["invoices"] !== [] &&
                ($s["request"]["definition"]["status"] ?? null) !== "pending",
        ];
        if ($mode === "owner") {
            $result["request_operation_id"] = EntityId::generate()->value;
        }
        if ($mode === "staff") {
            $result['student_id'] = $s['student']->id->value;
            $result['term_id'] = $s['row']['term_id'];
            $result["account_id"] =
            $s["account"] === null
            ? null
            : (string) $s["account"]->aggregateId();
            $result["has_retained_template"] = $saved !== null;
            $this->same($s["actor"]);
        }
        $final = $this->scope($bill, $mode);
        if ($final["actor"]->value !== $s["actor"]->value) {
            throw new AccessDeniedException();
        }
        return $result;
    }
}
