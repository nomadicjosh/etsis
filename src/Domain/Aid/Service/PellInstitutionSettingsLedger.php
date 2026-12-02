<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\Event\PellInstitutionSettingsWereRecorded;
use Domain\Aid\PellInstitutionSettings;
use Domain\Aid\ValueObject\PellAwardYearCatalog;
use Domain\Aid\ValueObject\PellInstitutionSettingsId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Per-year authoritative settings use the protected journal and its existing concurrency heads. */
final readonly class PellInstitutionSettingsLedger implements PellInstitutionPolicy
{
    public function __construct(private HistoricalEventStore $history)
    {
    }

    public static function id(int $year): EntityId
    {
        PellAwardYearCatalog::forYear($year);
        return DerivedIdentity::from(
            new EntityId("01K7R0RPBZHV9PGY6NA4C6E1GW"),
            "sis.pell_institution:" . $year,
        );
    }

    private function stream(int $year): StreamReference
    {
        return new StreamReference(
            new PellInstitutionSettingsId(self::id($year)->value),
            "pell_institution_settings",
        );
    }

    public function load(int $year): array
    {
        $budget = new HistoryReadBudget(
            maximumEvents: 64,
            maximumBytes: 524288,
            maximumMilliseconds: 2000,
        );
        $items = [];
        $cursor = null;
        do {
            $page = $budget->page(
                $this->history,
                $this->stream($year),
                $cursor,
            );
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $p = $event->payload();
                $c = $stored->context;
                PellInstitutionSettings::validate($p);
                if (
                    !($event instanceof PellInstitutionSettingsWereRecorded) ||
                    (string) $event->aggregateId() !== self::id($year)->value ||
                    $event->playhead() !== count($items) + 1 ||
                    count($items) >= 64 ||
                    $c->actor === null ||
                    $c->reason === null ||
                    $c->origin !== "command" ||
                    $c->correlation?->value !== $p["operation_id"] ||
                    $p["definition"]["year"] !== $year ||
                    $p["definition"]["action_on"] !==
                        $c->effectiveAt?->format("Y-m-d") ||
                    ($items !== [] &&
                        $p["definition"]["action_on"] <
                            $items[count($items) - 1]["definition"][
                                "action_on"
                            ]) ||
                    LedgerSchema::hash([
                        $p["definition"],
                        $c->reason,
                        $p["input_hash"],
                    ]) !== $p["intent"]
                ) {
                    throw new CorruptHistoryException();
                }
                $items[] = [
                    "version" => $event->playhead(),
                    "event_id" => (string) $event->eventId(),
                    "operation_id" => $p["operation_id"],
                    "definition" => $p["definition"],
                    "input_hash" => $p["input_hash"],
                    "actor_id" => $c->actor->value,
                    "reason" => $c->reason,
                    "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
                ];
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if (count($items) !== $page->throughVersion) {
            throw new CorruptHistoryException();
        }
        return [
            "id" => self::id($year)->value,
            "version" => count($items),
            "definition" =>
                $items === [] ? null : $items[count($items) - 1]["definition"],
            "history" => $items,
        ];
    }

    public function forYear(int $year): array
    {
        PellAwardYearCatalog::requireAuthorization($year);
        $r = $this->load($year);
        if ($r["definition"] === null || !$r["definition"]["enabled"]) {
            throw new \InvalidArgumentException(
                trans(
                    "Review and enable institutional Pell settings for this award year.",
                ),
            );
        }
        $last = $r["history"][count($r["history"]) - 1];
        return $r["definition"]["settings"] + [
            "publication" => [
                "id" => $r["id"],
                "version" => $r["version"],
                "event_id" => $last["event_id"],
                "source_hash" => LedgerSchema::hash($r["definition"]),
            ],
        ];
    }

    public function record(
        int $year,
        array $definition,
        int $version,
        string $inputHash,
        EventContext $context,
    ): array {
        $r = $this->load($year);
        if ($version < 0 || $version >= 64 || $r["version"] !== $version) {
            throw new ConcurrentModificationException();
        }
        PellInstitutionSettings::definition($definition);
        if (
            $definition["year"] !== $year ||
            $definition["action_on"] !==
                $context->effectiveAt->format("Y-m-d") ||
            ($r["definition"] !== null &&
                $definition["action_on"] < $r["definition"]["action_on"])
        ) {
            throw new \InvalidArgumentException();
        }
        $event = PellInstitutionSettingsWereRecorded::occur(
            $this->stream($year)->aggregateId,
            [
                "definition" => $definition,
                "operation_id" => $context->correlation->value,
                "input_hash" => $inputHash,
                "intent" => LedgerSchema::hash([
                    $definition,
                    $context->reason,
                    $inputHash,
                ]),
            ],
            ["__aggregate_type" => "pell_institution_settings"],
        )->withPlayhead($version + 1);
        $this->history->append(
            $this->stream($year),
            $context->correlation,
            $version,
            $context,
            [$event],
        );
        return [
            "id" => $r["id"],
            "version" => $version + 1,
            "event_id" => (string) $event->eventId(),
        ];
    }
}
