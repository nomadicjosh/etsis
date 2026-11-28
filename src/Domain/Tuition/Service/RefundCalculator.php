<?php

declare(strict_types=1);

namespace Domain\Tuition\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\ValueObject\InvoiceCharge;
use Domain\Tuition\ValueObject\RefundSchema;

/** Internal withdrawal coordination. Callers authorize the student and own the shared transaction. */
final readonly class RefundCalculator
{
    public function __construct(
        private TuitionLedger $bills,
        private RefundLedger $settings,
        private AccountRepository $accounts,
        private RegistrationRepository $registrations,
        private LedgerControl $control,
        private AuditTrail $audit,
    ) {
    }

    public function quote(
        EntityId $student,
        EntityId $term,
        EntityId $enrollment,
        string $date,
        bool $early,
    ): ?array {
        $id = TuitionLedger::billId($student, $term);
        if ($this->bills->records->find("bills", $id) === null) {
            return null;
        }
        $root = $this->bills->bill($id);
        $state = $root->state();
        $row = $this->bills->records->account($student, $term);
        $account =
        $row === null
        ? null
        : $this->accounts->get(new AccountId($row["id"]));
        if (
            $account !== null &&
            ($account->studentId()->value !== $student->value ||
                $account->termId()->value !== $term->value ||
                $account->balance()->currency !==
                    $state["snapshot"]["definition"]["currency"])
        ) {
            throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        }
        $policy = $this->settings->selected(
            $row === null ? null : new EntityId($row["id"]),
            new EntityId($state["snapshot"]["schedule_id"]),
        );
        if ($policy === null) {
            return null;
        }
        if (($policy["manual"] ?? false) === true) {
            return [
                "policy" => null,
                "summary" => [
                    "manual" => true,
                    "name" => "",
                    "minor" => 0,
                    "currency" => $state["snapshot"]["definition"]["currency"],
                    "revision" => LedgerSchema::hash([
                        $policy,
                        $enrollment->value,
                        $date,
                        $early,
                    ]),
                ],
            ];
        }
        $anchor = $this->registrations
            ->term($term)
            ->dates->start->format("Y-m-d");
        $percent = RefundSchema::percent($policy["definition"], $anchor, $date);
        $reserved = [];
        $offsets = [];
        $attributed = [];
        foreach ($state["refunds"] ?? [] as $case) {
            foreach ($case["lines"] as $line) {
                $source = $line["source_id"];
                $offsets[$source] =
                ($offsets[$source] ?? 0) + $line["offset_minor"];
                if ($case["status"] === "pending") {
                    $reserved[$source] =
                    ($reserved[$source] ?? 0) + $line["minor"];
                }
            }
            if ($case["status"] === "approved") {
                foreach ($case["decision"] as $decision) {
                    if ($decision["minor"] === 0) {
                        continue;
                    }
                    $operation = \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
                        new EntityId($case["decision_operation_id"]),
                        $decision["source_id"],
                    );
                    $entry =
                    $account?->entry($operation) ??
                    throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
                    if ($entry["minor"] !== $decision["minor"]) {
                        throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
                    }
                    if (!$entry["reversed"]) {
                        $attributed[$decision["source_id"]] =
                        ($attributed[$decision["source_id"]] ?? 0) +
                        $entry["minor"];
                    }
                }
            }
        }
        $lines = [];
        $revisionLines = [];
        $estimate = 0;
        foreach ($state["invoices"] as $invoice) {
            if (
                $invoice["account_id"] !== null &&
                $invoice["account_id"] !== $row["id"]
            ) {
                throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
            }
            $courses = $root->invoiceCourses($invoice["invoice_id"]);
            foreach ($invoice["lines"] as $line) {
                if (
                    $line["minor"] === 0 ||
                    !in_array(
                        $line["source"],
                        $policy["definition"]["sources"],
                        true,
                    ) ||
                    ($early && $line["source"] !== "term_tuition")
                ) {
                    continue;
                }
                $eligible = 0;
                if (
                    $line["source"] === "term_tuition" &&
                    isset($courses[$enrollment->value])
                ) {
                    $credits = array_sum(
                        array_column($courses, "credits_milli"),
                    );
                    if ($credits > 0) {
                        $eligible = intdiv(
                            $line["minor"] *
                                $courses[$enrollment->value]["credits_milli"] +
                                intdiv($credits, 2),
                            $credits,
                        );
                    }
                } elseif ($line["enrollment_id"] === $enrollment->value) {
                    $eligible = $line["minor"];
                }
                if ($eligible === 0) {
                    continue;
                }
                $source = InvoiceCharge::operation(
                    $invoice["invoice_id"],
                    $line,
                );
                $entry =
                $account?->entry($source) ??
                throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
                if (
                    $entry["minor"] !== $line["minor"] ||
                    $entry["currency"] !== $invoice["currency"]
                ) {
                    throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
                }
                $credited = $entry["reversed"]
                ? $entry["minor"]
                : $entry["credited_minor"];
                $target = intdiv($eligible * $percent + 5000, 10000);
                $estimate += min($target, max(0, $line["minor"] - $credited));
                $revisionLines[] = [$source->value, $entry["minor"], $credited];
                $held = $reserved[$source->value] ?? 0;
                $offset = min(
                    $target,
                    max(
                        0,
                        $credited -
                            ($attributed[$source->value] ?? 0) -
                            ($offsets[$source->value] ?? 0),
                    ),
                );
                $lines[] = [
                    "source_id" => $source->value,
                    "invoice_id" => $invoice["invoice_id"],
                    "name" => $line["name"],
                    "original_minor" => $line["minor"],
                    "eligible_minor" => $eligible,
                    "credited_minor" => $credited,
                    "reserved_minor" => $held,
                    "offset_minor" => $offset,
                    "minor" => min(
                        max(0, $target - $offset),
                        max(0, $line["minor"] - $credited - $held),
                    ),
                ];
            }
        }
        if (count($lines) > 100) {
            throw new \DomainException(
                "Review a larger withdrawal separately.",
            );
        }
        return [
            "policy" => $policy,
            "anchor_on" => $anchor,
            "currency" => $state["snapshot"]["definition"]["currency"],
            "lines" => $lines,
            "summary" => [
                "name" => $policy["definition"]["name"],
                "minor" => $estimate,
                "currency" => $state["snapshot"]["definition"]["currency"],
                "revision" => LedgerSchema::hash([
                    $policy,
                    $anchor,
                    $date,
                    $early,
                    $enrollment->value,
                    $revisionLines,
                ]),
            ],
        ];
    }

    public function stage(
        EntityId $student,
        EntityId $term,
        EntityId $enrollment,
        string $date,
        bool $early,
        string $label,
        ?string $expected,
        EventContext $context,
    ): ?array {
        $this->control->records->lock();
        $q = $this->quote($student, $term, $enrollment, $date, $early);
        if (($q["summary"]["revision"] ?? null) !== $expected) {
            throw new ConcurrentModificationException();
        }
        if ($q === null || $q["policy"] === null) {
            return null;
        }
        $bill = TuitionLedger::billId($student, $term);
        $id = \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
            $context->correlation,
            "tuition-refund",
        );
        $root = $this->bills->bill($bill);
        $d = array_intersect_key(
            $q,
            array_flip(["policy", "anchor_on", "currency", "lines"]),
        ) + [
            "id" => $id->value,
            "enrollment_id" => $enrollment->value,
            "drop_operation_id" => $context->correlation->value,
            "effective_on" => $date,
            "section_label" => $root->acceptedCourse($enrollment->value)[
                "section_label"
            ],
            "early" => $early,
        ];
        $cause = new EventContext(
            $context->actor,
            $context->effectiveAt,
            $id,
            $context->correlation,
            "Refund credit proposed from an accepted withdrawal.",
        );
        $root = $this->bills->record(
            $bill,
            $id,
            "refund_proposed",
            $d,
            $root->playhead(),
            $cause,
        );
        $case = $root->state()["refunds"][$id->value];
        $this->settings->records->case($id, $bill, [
            "status" => $case["status"],
            "source_hash" => LedgerSchema::hash($case),
        ]);
        $this->audit->record($context->actor, "tuition.refund_proposed", $id);
        return [
            "id" => $id->value,
            "status" => $case["status"],
            "minor" => array_sum(array_column($case["lines"], "minor")),
            "currency" => $case["currency"],
        ];
    }

    public function pending(
        EntityId $student,
        EntityId $term,
        EntityId $enrollment,
    ): bool {
        $id = TuitionLedger::billId($student, $term);
        if ($this->bills->records->find("bills", $id) === null) {
            return false;
        }
        foreach ($this->bills->bill($id)->state()["refunds"] ?? [] as $case) {
            if (
                $case["enrollment_id"] === $enrollment->value &&
                $case["status"] === "pending"
            ) {
                return true;
            }
        }
        return false;
    }
}
