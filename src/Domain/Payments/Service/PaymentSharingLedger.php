<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Payments\Repository\PaymentSharingRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;

/** Protected link and immutable checkout facts. Callers authorize and own the transaction. */
final readonly class PaymentSharingLedger
{
    public function __construct(
        public PaymentSharingRepository $records,
        private HistoricalEventStore $history,
        private HistoricalEventEvidence $evidence,
    ) {
    }
    public static function stream(string $kind, EntityId $id): StreamReference
    {
        return $kind === "link"
        ? new StreamReference(
            new \Domain\Payments\ValueObject\PayerLinkId($id->value),
            "payer_link",
        )
        : new StreamReference(
            new \Domain\Payments\ValueObject\PaymentCheckoutId($id->value),
            "payment_checkout",
        );
    }
    public function load(string $kind, EntityId $id): ?array
    {
        $row =
        $kind === "link"
        ? $this->records->link($id)
        : $this->records->checkout($id);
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
            $stored->context->actor?->value !== $p["definition"]["owner_id"] ||
            $stored->context->origin !== "command" ||
            $stored->context->correlation?->value !== $p["operation_id"] ||
            $p["intent"] !==
                LedgerSchema::hash([
                    $p["definition"],
                    $stored->context->reason,
                ]) ||
            ($kind === "link" &&
                ($p["definition"]["account_id"] !== $id->value ||
                    $row["status"] !== $p["definition"]["status"] ||
                    $row["token_hash"] !== $p["definition"]["token_hash"])) ||
            ($kind === "checkout" &&
                ($p["definition"]["payment_id"] !== $id->value ||
                    $row["account_id"] !== $p["definition"]["account_id"] ||
                    $row["origin"] !== $p["definition"]["origin"] ||
                    $stored->event->playhead() !== 1))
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
    public function record(
        string $kind,
        EntityId $id,
        array $definition,
        int $expected,
        EventContext $context,
        ?string $sealedToken = null,
    ): array {
        $stream = self::stream($kind, $id);
        $class =
        $kind === "link"
        ? \Domain\Payments\Event\PayerLinkWasRecorded::class
        : \Domain\Payments\Event\PaymentCheckoutWasStarted::class;
        $event = $class
        ::occur(
            $stream->aggregateId,
            [
                    "definition" => $definition,
                    "operation_id" => $context->correlation->value,
                    "intent" => LedgerSchema::hash([
                        $definition,
                        $context->reason,
                    ]),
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
        $data = [
            "version" => $expected + 1,
            "event_id" => (string) $event->eventId(),
            "source_hash" => LedgerSchema::hash($definition),
        ];
        if ($kind === "link") {
            $this->records->saveLink(
                $id,
                $data + [
                    "status" => $definition["status"],
                    "token_hash" => $definition["token_hash"],
                    "sealed_token" => $sealedToken,
                ],
                $expected,
            );
        } else {
            $this->records->addCheckout(
                $id,
                $data + [
                    "account_id" => $definition["account_id"],
                    "origin" => $definition["origin"],
                ],
            );
        }
        return $this->load($kind, $id) ?? throw new CorruptHistoryException();
    }
    public function checkout(array $payment): ?array
    {
        if (($payment["context_event_id"] ?? null) === null) {
            return null;
        }
        $ctx =
        $this->load("checkout", new EntityId($payment["id"])) ??
        throw new CorruptHistoryException();
        $this->assertCheckoutSource($payment, $ctx);
        return $ctx;
    }

    /** Verify a selected protected checkout against its retained payment and original payer grant. */
    public function assertCheckoutSource(array $payment, array $ctx): void
    {
        $d = $ctx["definition"];
        if ($ctx["event_id"] !== $payment["context_event_id"] || $d["payment_id"] !== $payment["id"]) {
            throw new CorruptHistoryException();
        }
        foreach (
            [
                "account_id",
                "owner_user_id" => "owner_id",
                "currency",
                "payer_link_id" => "link_id",
                "amount_minor" => "minor",
            ] as $from => $to
        ) {
            if (is_int($from)) {
                $from = $to;
            }
            if (
                ($from === "amount_minor"
                    ? (int) $payment[$from]
                    : $payment[$from] ?? null) !== $d[$to]
            ) {
                throw new CorruptHistoryException();
            }
        }
        if ($d["link_id"] !== null) {
            $link = $this->evidence->recordedEvent(
                new EntityId($d["link_event_id"]),
            );
            $l = $link->event->payload()["definition"] ?? [];
            if (
                !(
                    $link->event instanceof
                    \Domain\Payments\Event\PayerLinkWasRecorded
                ) ||
                (string) $link->event->aggregateId() !== $d["link_id"] ||
                $link->context->actor?->value !== $d["owner_id"] ||
                $link->context->origin !== "command" ||
                $link->context->correlation?->value !==
                    $link->event->payload()["operation_id"] ||
                $link->event->payload()["intent"] !==
                    LedgerSchema::hash([$l, $link->context->reason]) ||
                ($l["status"] ?? null) !== "active" ||
                $l["account_id"] !== $d["account_id"] ||
                $l["owner_id"] !== $d["owner_id"] ||
                $l["person_id"] !== $d["person_id"] ||
                $l["student_id"] !== $d["student_id"] ||
                $l["term_id"] !== $d["term_id"]
            ) {
                throw new CorruptHistoryException();
            }
        }
    }
    public function recordedAt(EntityId $payment): string
    {
        $context =
        $this->load("checkout", $payment) ??
        throw new CorruptHistoryException();
        $stream = new StreamReference(
            new \Domain\Finance\ValueObject\AccountId(
                $context["definition"]["account_id"],
            ),
            "student_account",
        );
        $budget = new \Domain\Shared\EventSourcing\HistoryReadBudget(
            maximumEvents: 2000,
            maximumBytes: 8388608,
            maximumMilliseconds: 1500,
        );
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            foreach ($page->events as $stored) {
                if (
                    $stored->event instanceof
                        \Domain\Finance\Event\AccountEntryWasPosted &&
                    $stored->event->payload()["operation_id"] ===
                        $payment->value
                ) {
                    if (
                        $stored->event->payload()["type"] !== "payment" ||
                        $stored->context->actor?->value !==
                            $context["definition"]["owner_id"]
                    ) {
                        throw new CorruptHistoryException();
                    }
                    return \DateTimeImmutable::createFromInterface(
                        $stored->event->recordedAt(),
                    )
                        ->setTimezone(new \DateTimeZone("UTC"))
                        ->format("Y-m-d H:i:s T");
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        throw new CorruptHistoryException();
    }
    public function reference(array $payment): ?array
    {
        $c = $this->checkout($payment);
        if ($c === null) {
            return null;
        }
        return ["event_id" => $c["event_id"]] +
        array_intersect_key(
            $c["definition"],
            array_flip([
                    "payment_id",
                    "account_id",
                    "owner_id",
                    "origin",
                    "link_id",
                    "link_event_id",
                ]),
        );
    }
}
