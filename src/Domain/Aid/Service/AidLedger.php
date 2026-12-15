<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\Event\AidFundWasPublished;
use Domain\Aid\Event\AidPackageWasRecorded;
use Domain\Aid\Repository\AidRepository;
use Domain\Aid\ValueObject\AidFundId;
use Domain\Aid\ValueObject\AidPackageId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;

/** Reconstructible routing headers. Definitions and student decisions live in the one protected journal. */
final readonly class AidLedger
{
    public function __construct(
        public AidRepository $records,
        private HistoricalEventStore $history,
    ) {
    }

    public function stream(string $kind, EntityId $id): StreamReference
    {
        return match ($kind) {
            "funds" => new StreamReference(
                new AidFundId($id->value),
                "aid_fund",
            ),
            "packages" => new StreamReference(
                new AidPackageId($id->value),
                "aid_package",
            ),
        };
    }

    public function verified(
        string $kind,
        EntityId $id,
        StoredEvent $stored,
    ): array {
        $p = $stored->event->payload();
        $class =
        $kind === "funds"
        ? AidFundWasPublished::class
        : AidPackageWasRecorded::class;
        if (
            !($stored->event instanceof $class) ||
            (string) $stored->event->aggregateId() !== $id->value ||
            $stored->context->actor === null ||
            $stored->context->reason === null ||
            $stored->context->origin !== "command" ||
            $stored->context->correlation?->value !== $p["operation_id"] ||
            $stored->operation?->value !== $p["operation_id"] ||
            $p["intent"] !==
                LedgerSchema::hash([$p["definition"], $stored->context->reason])
        ) {
            throw new CorruptHistoryException();
        }
        return [
            "id" => $id->value,
            "version" => $stored->event->playhead(),
            "event_id" => (string) $stored->event->eventId(),
            "definition" => $p["definition"],
            "actor_id" => $stored->context->actor->value,
            "reason" => $stored->context->reason,
            "recorded_on" => $stored->recordedAt->format("Y-m-d"),
        ];
    }

    public function load(string $kind, EntityId $id): ?array
    {
        $row = $this->records->find($kind, $id);
        $stored = $this->history->latest($this->stream($kind, $id));
        if ($row === null && $stored === null) {
            return null;
        }
        if ($row === null || $stored === null) {
            throw new CorruptHistoryException();
        }
        $r = $this->verified($kind, $id, $stored);
        $d = $r["definition"];
        if (
            (int) $row["version"] !== $r["version"] ||
            $row["event_id"] !== $r["event_id"] ||
            $row["source_hash"] !== LedgerSchema::hash($d) ||
            $row["currency"] !== $d["currency"] ||
            $r["version"] < 1 ||
            $r["version"] > ($kind === "funds" ? 64 : 4) ||
            ($kind === "funds" && $row["name"] !== $d["name"])
        ) {
            throw new CorruptHistoryException();
        }
        if ($kind === "packages") {
            foreach (
                ["account_id", "student_id", "term_id", "status"] as $key
            ) {
                if ($row[$key] !== $d[$key]) {
                    throw new CorruptHistoryException();
                }
            }
            $all = $this->history($id);
            if (count($all) !== $r["version"] || $all[count($all) - 1] !== $r) {
                throw new CorruptHistoryException();
            }
        }
        return $r;
    }

    public static function transition(?array $prior, array $next): void
    {
        $d = $next["definition"];
        if ($prior === null) {
            if ($d["status"] !== "offered") {
                throw new CorruptHistoryException();
            }
            return;
        }
        $old = $prior["definition"];
        $allowed = match ($old["status"]) {
            "offered" => ["accepted", "declined", "cancelled"],
            "accepted" => ["disbursed", "cancelled"],
            "disbursed" => ["returned"],
            default => [],
        };
        if (
            !in_array($d["status"], $allowed, true) ||
            ($d["status"] === "returned" &&
                ($d["return"]["event_id"] !== $prior["event_id"] ||
                    $d["disbursement"] !== $old["disbursement"]))
        ) {
            throw new CorruptHistoryException();
        }
        foreach (["status", "disbursement", "return"] as $field) {
            unset($old[$field], $d[$field]);
        }
        if (LedgerSchema::hash($old) !== LedgerSchema::hash($d)) {
            throw new CorruptHistoryException();
        }
    }

    public function history(EntityId $id, string $kind = 'packages'): array
    {
        $funds = $kind === 'funds';
        $budget = new HistoryReadBudget(
            maximumEvents: $funds ? 64 : 4,
            maximumBytes: $funds ? 1048576 : 262144,
            maximumMilliseconds: 1500,
        );
        $cursor = null;
        $items = [];
        $prior = null;
        do {
            $page = $budget->page(
                $this->history,
                $this->stream($kind, $id),
                $cursor,
            );
            foreach ($page->events as $stored) {
                $r = $this->verified($kind, $id, $stored);
                if ($r["version"] !== count($items) + 1) {
                    throw new CorruptHistoryException();
                }
                if (!$funds) {
                    self::transition($prior, $r);
                } elseif ($prior !== null && $prior['definition']['currency'] !== $r['definition']['currency']) {
                    throw new CorruptHistoryException();
                }
                $items[] = $r;
                $prior = $r;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return $items;
    }

    public function record(
        string $kind,
        EntityId $id,
        array $d,
        int $expected,
        EventContext $context,
    ): array {
        $stream = $this->stream($kind, $id);
        $class =
        $kind === "funds"
        ? AidFundWasPublished::class
        : AidPackageWasRecorded::class;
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
        $this->records->save(
            $kind,
            $id,
            self::header($kind, $d, $expected + 1, (string) $event->eventId()),
            $expected,
        );
        return [
            "id" => $id->value,
            "version" => $expected + 1,
            "event_id" => (string) $event->eventId(),
        ];
    }
    public static function header(string $kind, array $d, int $position, string $eventId): array
    {
        $extra =
        $kind === "funds"
        ? ["name" => $d["name"]]
        : array_intersect_key(
            $d,
            array_flip([
                        "account_id",
                        "student_id",
                        "term_id",
                        "status",
                    ]),
        );
        return [
            "version" => $position,
            "event_id" => $eventId,
            "source_hash" => LedgerSchema::hash($d),
            "currency" => $d["currency"],
        ] + $extra;
    }
}
