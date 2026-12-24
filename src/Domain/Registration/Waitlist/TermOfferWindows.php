<?php

declare(strict_types=1);

namespace Domain\Registration\Waitlist;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Codefy\Domain\EventSourcing\DomainEvent;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;

/**
 * A term's published waitlist seat offer windows: an ordered schedule of one to five steps. The first step
 * applies from the start; each later step applies from its recorded UTC instant. A publication governs only
 * offers issued after it; issued offers keep their recorded deadline and hours.
 */
final class TermOfferWindows extends EventSourcedAggregate
{
    public const string STREAM = "term_waitlist_offer_windows";
    public const int MAXIMUM_STEPS = 5;
    public const int MAXIMUM_VERSION = 999;
    public const array FIELDS = [
        "publication_id",
        "previous_publication_id",
        "definition",
        "review_hash",
    ];
    private ?array $current = null;
    private array $operations = [];

    public static function validate(#[\SensitiveParameter] array $p): void
    {
        try {
            if (
                count($p) !== count(self::FIELDS) || array_diff(array_keys($p), self::FIELDS) !== [] ||
                !is_string($p["review_hash"]) || !preg_match('/^[a-f0-9]{64}$/D', $p["review_hash"])
            ) {
                throw new CorruptHistoryException();
            }
            new EntityId($p["publication_id"]);
            if ($p["previous_publication_id"] !== null) {
                if ($p["previous_publication_id"] === $p["publication_id"]) {
                    throw new CorruptHistoryException();
                }
                new EntityId($p["previous_publication_id"]);
            }
            // Strictly typed and closed; stored payloads may hold its keys in canonical order.
            self::definition($p["definition"]);
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }

    /**
     * The canonical definition, or an exception when the value is not one. Steps are canonical: the first
     * has only its hours, every later step has a strictly later UTC start.
     */
    public static function definition(mixed $d): array
    {
        if (!is_array($d)) {
            throw new \InvalidArgumentException();
        }
        $keys = array_keys($d);
        sort($keys);
        if ($keys !== ["steps", "term_code", "term_id", "timezone"]) {
            throw new \InvalidArgumentException();
        }
        new EntityId($d["term_id"]);
        if (
            !is_string($d["term_code"]) || $d["term_code"] === "" || mb_strlen($d["term_code"]) > 100 ||
            !is_string($d["timezone"]) || $d["timezone"] === "" || strlen($d["timezone"]) > 64
        ) {
            throw new \InvalidArgumentException();
        }
        // The institution time zone at publication, for display; it never decides a step.
        new \DateTimeZone($d["timezone"]);
        return [
            "term_id" => $d["term_id"],
            "term_code" => $d["term_code"],
            "timezone" => $d["timezone"],
            "steps" => self::steps($d["steps"]),
        ];
    }

    /**
     * Canonical steps: one to five, the first without a start, hours from one through 336.
     *
     * @return list<array{offer_hours:int,starts_at?:string}>
     */
    public static function steps(mixed $steps): array
    {
        if (!is_array($steps) || !array_is_list($steps) || $steps === [] || count($steps) > self::MAXIMUM_STEPS) {
            throw new \InvalidArgumentException();
        }
        $canonical = [];
        $previous = null;
        foreach ($steps as $index => $step) {
            if (!is_array($step)) {
                throw new \InvalidArgumentException();
            }
            $keys = array_keys($step);
            sort($keys);
            if ($keys !== ($index === 0 ? ["offer_hours"] : ["offer_hours", "starts_at"])) {
                throw new \InvalidArgumentException();
            }
            $hours = $step["offer_hours"];
            if (!is_int($hours) || $hours < 1 || $hours > WaitlistPolicy::MAXIMUM_OFFER_HOURS) {
                throw new \InvalidArgumentException();
            }
            if ($index === 0) {
                $canonical[] = ["offer_hours" => $hours];
                continue;
            }
            $start = WaitlistPolicy::drawTime($step["starts_at"]);
            if ($start === null || ($previous !== null && $start <= $previous)) {
                throw new \InvalidArgumentException();
            }
            $previous = $start;
            $canonical[] = ["offer_hours" => $hours, "starts_at" => $start];
        }
        return $canonical;
    }

    /**
     * The step that governs an offer issued at this instant.
     *
     * @return array{step:int,offer_hours:int,starts_at:?string}
     */
    public static function stepAt(array $definition, \DateTimeImmutable $at): array
    {
        $now = $at->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z');
        $chosen = ["step" => 1, "offer_hours" => $definition["steps"][0]["offer_hours"], "starts_at" => null];
        foreach ($definition["steps"] as $index => $step) {
            if ($index > 0 && $step["starts_at"] <= $now) {
                $chosen = [
                    "step" => $index + 1,
                    "offer_hours" => $step["offer_hours"],
                    "starts_at" => $step["starts_at"],
                ];
            }
        }
        return $chosen;
    }

    public function acceptHistorical(DomainEvent $event): void
    {
        if (
            !($event instanceof WaitlistOfferWindowsWerePublished) ||
            !$event->aggregateId()->equals($this->aggregateId()) ||
            $event->playhead() !== $this->playhead() + 1 ||
            $event->playhead() > self::MAXIMUM_VERSION
        ) {
            throw new CorruptHistoryException();
        }
        self::validate($event->payload());
        $this->applyThat($event);
        $this->playhead = $event->playhead();
    }

    public function whenWaitlistOfferWindowsWerePublished(WaitlistOfferWindowsWerePublished $event): void
    {
        $p = $event->payload();
        if (
            $p["definition"]["term_id"] !== (string) $this->aggregateId() ||
            $p["previous_publication_id"] !== ($this->current["publication_id"] ?? null) ||
            isset($this->operations[$p["publication_id"]])
        ) {
            throw new CorruptHistoryException();
        }
        $this->current = $p;
        $this->operations[$p["publication_id"]] = [
            "publication_id" => $p["publication_id"],
            "version" => $event->playhead(),
            "review_hash" => $p["review_hash"],
        ];
    }

    public function current(): ?array
    {
        return $this->current;
    }

    public function operation(string $id): ?array
    {
        return $this->operations[$id] ?? null;
    }
}
