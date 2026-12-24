<?php

declare(strict_types=1);

namespace Domain\Registration\Waitlist;

use Domain\Shared\Exception\ValidationException;

/**
 * A retained per-section decision. "oldest_may_register" is the original first-accepted allocation; a
 * "timed_offer" section holds an opened seat for the next eligible request until its offer deadline.
 */
final readonly class WaitlistPolicy
{
    public const string OLDEST = "oldest_may_register";
    public const string TIMED_OFFER = "timed_offer";
    public const int DEFAULT_OFFER_HOURS = 48;
    public const int MAXIMUM_OFFER_HOURS = 336;

    public function __construct(
        public bool $enabled,
        public int $maximumActive,
        public string $allocation = self::OLDEST,
        public ?int $offerHours = null,
    ) {
        if ($maximumActive < 1 || $maximumActive > 100) {
            throw new ValidationException([
                [
                    "field" => "maximum_active",
                    "message" => "Use a waitlist limit from one through one hundred.",
                ],
            ]);
        }
        if (
            !in_array($allocation, [self::OLDEST, self::TIMED_OFFER], true) ||
            ($allocation === self::OLDEST) !== ($offerHours === null) ||
            ($offerHours !== null && ($offerHours < 1 || $offerHours > self::MAXIMUM_OFFER_HOURS))
        ) {
            throw new ValidationException([
                [
                    "field" => "offer_hours",
                    "message" => "Use a seat offer window from one through 336 hours.",
                ],
            ]);
        }
    }
    public static function from(array $data): self
    {
        $keys = array_keys($data);
        sort($keys);
        $timed = ($data["allocation"] ?? null) === self::TIMED_OFFER;
        $expected = $timed
        ? ["allocation", "enabled", "maximum_active", "offer_hours", "ordering"]
        : ["allocation", "enabled", "maximum_active", "ordering"];
        if (
            $keys !== $expected ||
            !is_bool($data["enabled"]) ||
            !is_int($data["maximum_active"]) ||
            $data["ordering"] !== "accepted_fifo" ||
            !in_array($data["allocation"], [self::OLDEST, self::TIMED_OFFER], true) ||
            ($timed && !is_int($data["offer_hours"]))
        ) {
            throw new ValidationException([
                [
                    "field" => "policy",
                    "message" =>
                        "Select first-accepted ordering with oldest-request registration or timed seat offers.",
                ],
            ]);
        }
        return new self(
            $data["enabled"],
            $data["maximum_active"],
            $data["allocation"],
            $timed ? $data["offer_hours"] : null,
        );
    }
    public function timedOffers(): bool
    {
        return $this->allocation === self::TIMED_OFFER;
    }
    public function describe(): array
    {
        return [
            "enabled" => $this->enabled,
            "maximum_active" => $this->maximumActive,
            "ordering" => "accepted_fifo",
            "allocation" => $this->allocation,
        ] + ($this->offerHours === null ? [] : ["offer_hours" => $this->offerHours]);
    }
    public static function hash(array $data): string
    {
        $canonical = static function (array $value) use (&$canonical): array {
            if (!array_is_list($value)) {
                ksort($value);
            }
            return array_map(
                static fn(mixed $v): mixed => is_array($v) ? $canonical($v) : $v,
                $value,
            );
        };
        return hash(
            "sha256",
            json_encode($canonical($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }
}
