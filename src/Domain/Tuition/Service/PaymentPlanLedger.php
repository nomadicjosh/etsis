<?php

declare(strict_types=1);

namespace Domain\Tuition\Service;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Repository\PaymentPlanRepository;

/** Internal self-contained publications. Authorized callers own transactions and finance locks. */
final readonly class PaymentPlanLedger
{
    public function __construct(
        public PaymentPlanRepository $records,
        private HistoricalEventStore $history,
    ) {
    }
    public static function assignmentId(EntityId $schedule): EntityId
    {
        return \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
            $schedule,
            "payment-plan-default",
        );
    }
    public static function stream(string $kind, EntityId $id): StreamReference
    {
        return match ($kind) {
            "templates" => new StreamReference(
                new \Domain\Tuition\ValueObject\PaymentPlanTemplateId(
                    $id->value,
                ),
                "payment_plan_template",
            ),
            "assignments" => new StreamReference(
                new \Domain\Tuition\ValueObject\PaymentPlanAssignmentId(
                    $id->value,
                ),
                "payment_plan_assignment",
            ),
            "requests" => new StreamReference(
                new \Domain\Tuition\ValueObject\PaymentPlanRequestId(
                    $id->value,
                ),
                "payment_plan_request",
            ),
            "plans" => new StreamReference(
                new \Domain\Tuition\ValueObject\AccountPaymentPlanId(
                    $id->value,
                ),
                "account_payment_plan",
            ),
            default => throw new \InvalidArgumentException(),
        };
    }
    public function setting(string $kind, EntityId $id): ?array
    {
        $row = $this->records->find($kind, $id);
        $stored = $this->history->latest(self::stream($kind, $id));
        if ($row === null && $stored === null) {
            return null;
        }
        $p = $stored?->event->payload();
        if (
            $row === null ||
            $stored === null ||
            (int) $row["version"] !== $stored->event->playhead() ||
            $row["event_id"] !== (string) $stored->event->eventId() ||
            $row["source_hash"] !== LedgerSchema::hash($p["definition"]) ||
            $stored->context->actor === null ||
            $stored->context->reason === null ||
            $stored->context->origin !== "command" ||
            $stored->context->correlation?->value !== $p["operation_id"] ||
            $p["intent"] !==
                LedgerSchema::hash([
                    $p["definition"],
                    $stored->context->reason,
                ]) ||
            ($kind === "templates" &&
                ($row["name"] !== $p["definition"]["name"] ||
                    $row["currency"] !== $p["definition"]["currency"])) ||
            ($kind === "assignments" &&
                ($row["schedule_id"] !== $p["definition"]["schedule_id"] ||
                    self::assignmentId(new EntityId($row["schedule_id"]))
                        ->value !== $id->value)) ||
            (in_array($kind, ["plans", "requests"], true) &&
                ($row["bill_id"] !== $p["definition"]["bill_id"] ||
                    $row["status"] !== $p["definition"]["status"] ||
                    $p["definition"]["account_id"] !== $id->value))
        ) {
            throw new CorruptHistoryException();
        }
        return [
            "id" => $id->value,
            "version" => $stored->event->playhead(),
            "event_id" => (string) $stored->event->eventId(),
            "definition" => $p["definition"],
        ];
    }
    public function publish(
        string $kind,
        EntityId $id,
        array $d,
        int $expected,
        EventContext $context,
    ): void {
        $stream = self::stream($kind, $id);
        $class = match ($kind) {
            "templates"
            => \Domain\Tuition\Event\PaymentPlanTemplateWasRecorded::class,
            "assignments"
            => \Domain\Tuition\Event\PaymentPlanAssignmentWasRecorded::class,
            "plans"
            => \Domain\Tuition\Event\AccountPaymentPlanWasRecorded::class,
            "requests"
            => \Domain\Tuition\Event\PaymentPlanRequestWasRecorded::class,
        };
        $event = $class
        ::occur(
            $stream->aggregateId,
            [
                    "definition" => $d,
                    "operation_id" => $context->correlation->value,
                    "intent" => LedgerSchema::hash([$d, $context->reason]),
                ],
            ["__aggregate_type" => $stream->type],
        )
            ->withPlayhead($expected + 1);
        $this->history->append(
            $stream,
            $context->correlation,
            $expected,
            $context,
            [$event],
        );
        $data = match ($kind) {
            "templates" => ["name" => $d["name"], "currency" => $d["currency"]],
            "assignments" => ["schedule_id" => $d["schedule_id"]],
            "plans", "requests" => [
                "bill_id" => $d["bill_id"],
                "status" => $d["status"],
            ],
        };
        $this->records->save(
            $kind,
            $id,
            $data + [
                "version" => $expected + 1,
                "event_id" => (string) $event->eventId(),
                "source_hash" => LedgerSchema::hash($d),
            ],
            $expected,
        );
    }
}
