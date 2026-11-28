<?php

declare(strict_types=1);

namespace Domain\Tuition\Service;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Event\RefundAssignmentWasRecorded;
use Domain\Tuition\Event\RefundPolicyWasRecorded;
use Domain\Tuition\Repository\RefundRepository;
use Domain\Tuition\ValueObject\RefundAssignmentId;
use Domain\Tuition\ValueObject\RefundPolicyId;

/** Internal protected settings. Authorized callers own their transaction and the shared finance gate. */
final readonly class RefundLedger
{
    public function __construct(
        public RefundRepository $records,
        private HistoricalEventStore $history,
    ) {
    }
    public static function assignmentId(string $scope, EntityId $id): EntityId
    {
        return \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
            $id,
            "refund:" . $scope,
        );
    }
    private function stream(string $kind, EntityId $id): StreamReference
    {
        return match ($kind) {
            "policies" => new StreamReference(
                new RefundPolicyId($id->value),
                "tuition_refund_policy",
            ),
            "assignments" => new StreamReference(
                new RefundAssignmentId($id->value),
                "tuition_refund_assignment",
            ),
            default => throw new \InvalidArgumentException(),
        };
    }
    public function setting(string $kind, EntityId $id): ?array
    {
        $row = $this->records->find($kind, $id);
        $stream = $this->stream($kind, $id);
        $stored = $this->history->latest($stream);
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
            $stored->context->origin !== "command" ||
            $stored->context->correlation?->value !== $p["operation_id"] ||
            $p["intent"] !==
                LedgerSchema::hash([
                    $p["definition"],
                    $stored->context->reason,
                ]) ||
            ($kind === "policies" &&
                $row["name"] !== $p["definition"]["name"]) ||
            ($kind === "assignments" &&
                ($row["scope"] !== $p["definition"]["scope"] ||
                    $row["scope_id"] !== $p["definition"]["scope_id"]))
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
        $stream = $this->stream($kind, $id);
        $class = $kind === "policies" ? RefundPolicyWasRecorded::class : RefundAssignmentWasRecorded::class;
        $event = $class::occur(
            $stream->aggregateId,
            [
                "definition" => $d,
                "operation_id" => $context->correlation->value,
                "intent" => LedgerSchema::hash([$d, $context->reason]),
            ],
            ["__aggregate_type" => $stream->type],
        )->withPlayhead($expected + 1);
        $this->history->append(
            $stream,
            $context->correlation,
            $expected,
            $context,
            [$event],
        );
        $data =
        $kind === "policies"
        ? ["name" => $d["name"]]
        : ["scope" => $d["scope"], "scope_id" => $d["scope_id"]];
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
    public function selected(?EntityId $account, EntityId $schedule): ?array
    {
        foreach (
            ["account" => $account, "schedule" => $schedule] as $scope => $id
        ) {
            if ($id === null) {
                continue;
            }
            $a = $this->setting("assignments", self::assignmentId($scope, $id));
            if ($a === null || $a["definition"]["mode"] === "inherit") {
                continue;
            }
            if ($a["definition"]["mode"] === "manual") {
                return [
                    "manual" => true,
                    "assignment_id" => $a["id"],
                    "assignment_event_id" => $a["event_id"],
                ];
            }
            $p =
            $this->setting(
                "policies",
                new EntityId($a["definition"]["policy_id"]),
            ) ?? throw new CorruptHistoryException();
            return [
                "id" => $p["id"],
                "event_id" => $p["event_id"],
                "assignment_id" => $a["id"],
                "assignment_event_id" => $a["event_id"],
                "definition" => $p["definition"],
            ];
        }
        return null;
    }
}
