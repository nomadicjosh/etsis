<?php

declare(strict_types=1);

namespace Domain\Registration\Waitlist;

use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;

/**
 * A retained per-section decision. "oldest_may_register" is the original first-accepted allocation; a
 * "timed_offer" section holds an opened seat for the next eligible request until its offer deadline. Its window
 * is either explicit hours for this section, or "term": the term's published seat offer windows at offer time.
 *
 * Ordering is "accepted_fifo" (the original first-accepted order) or "ranked": staff-ranked priority groups,
 * each an AND of student facts, followed by an implicit group for everyone else. Within each group the order
 * is first-accepted, or a lottery drawn once at a set time for requests accepted before it; later requests
 * join their group's end in accepted order.
 */
final readonly class WaitlistPolicy
{
    public const string OLDEST = "oldest_may_register";
    public const string TIMED_OFFER = "timed_offer";
    public const string FIFO = "accepted_fifo";
    public const string RANKED = "ranked";
    public const string WITHIN_FIFO = "fifo";
    public const string WITHIN_LOTTERY = "lottery";
    /** A timed-offer section that follows its term's published seat offer windows at offer time. */
    public const string TERM_WINDOW = "term";
    public const int DEFAULT_OFFER_HOURS = 48;
    public const int MAXIMUM_OFFER_HOURS = 336;
    public const int MAXIMUM_GROUPS = 5;
    /** The longest queue a section may hold. */
    public const int MAXIMUM_ACTIVE = 100;
    public const int MAXIMUM_GROUP_PROGRAMS = 20;
    public const int MAXIMUM_CREDITS_MILLI = 999_000;
    /** Student facts a group can test, by the policy key that uses them. */
    public const array FACTS = [
        "program_ids" => "program_id",
        "minimum_earned_credits_milli" => "earned_credits_milli",
        "needed_for_degree" => "needed_for_degree",
    ];
    private const array ORDERING_KEYS = ["ordering", "priority_groups", "within", "lottery_draw_at"];

    /**
     * @param list<array{label:string,program_ids?:list<string>,minimum_earned_credits_milli?:int,
     *     needed_for_degree?:true}> $priorityGroups
     */
    public function __construct(
        public bool $enabled,
        public int $maximumActive,
        public string $allocation = self::OLDEST,
        public ?int $offerHours = null,
        public string $ordering = self::FIFO,
        public array $priorityGroups = [],
        public ?string $within = null,
        public ?string $lotteryDrawAt = null,
        public ?string $offerWindow = null,
    ) {
        if ($maximumActive < 1 || $maximumActive > self::MAXIMUM_ACTIVE) {
            throw new ValidationException([
                [
                    "field" => "maximum_active",
                    "message" => "Use a waitlist limit from one through one hundred.",
                ],
            ]);
        }
        $termWindow = $offerWindow === self::TERM_WINDOW;
        if (
            !in_array($allocation, [self::OLDEST, self::TIMED_OFFER], true) ||
            ($offerWindow !== null && !$termWindow) ||
            ($allocation === self::OLDEST && ($offerHours !== null || $termWindow)) ||
            ($allocation === self::TIMED_OFFER && ($offerHours === null) === !$termWindow) ||
            ($offerHours !== null && ($offerHours < 1 || $offerHours > self::MAXIMUM_OFFER_HOURS))
        ) {
            throw new ValidationException([
                [
                    "field" => "offer_hours",
                    "message" => "Use a seat offer window from one through 336 hours.",
                ],
            ]);
        }
        self::validateOrdering($ordering, $priorityGroups, $within, $lotteryDrawAt);
    }
    public static function from(array $data): self
    {
        $keys = array_keys($data);
        sort($keys);
        $timed = ($data["allocation"] ?? null) === self::TIMED_OFFER;
        $termWindow = $timed && array_key_exists("offer_window", $data);
        $ranked = ($data["ordering"] ?? null) === self::RANKED;
        $lottery = $ranked && ($data["within"] ?? null) === self::WITHIN_LOTTERY;
        $expected = ["allocation", "enabled", "maximum_active", "ordering"];
        if ($timed) {
            $expected[] = $termWindow ? "offer_window" : "offer_hours";
        }
        if ($ranked) {
            array_push($expected, "priority_groups", "within");
        }
        if ($lottery) {
            $expected[] = "lottery_draw_at";
        }
        sort($expected);
        if (
            $keys !== $expected ||
            !is_bool($data["enabled"]) ||
            !is_int($data["maximum_active"]) ||
            !in_array($data["ordering"], [self::FIFO, self::RANKED], true) ||
            !in_array($data["allocation"], [self::OLDEST, self::TIMED_OFFER], true) ||
            ($timed && !$termWindow && !is_int($data["offer_hours"])) ||
            ($termWindow && $data["offer_window"] !== self::TERM_WINDOW) ||
            ($ranked && (!is_array($data["priority_groups"]) || !array_is_list($data["priority_groups"]))) ||
            ($ranked && !is_string($data["within"])) ||
            ($lottery && !is_string($data["lottery_draw_at"]))
        ) {
            throw new ValidationException([
                [
                    "field" => "policy",
                    "message" =>
                        "Select first-accepted or ranked ordering with oldest-request registration " .
                        "or timed seat offers.",
                ],
            ]);
        }
        return new self(
            $data["enabled"],
            $data["maximum_active"],
            $data["allocation"],
            $timed && !$termWindow ? $data["offer_hours"] : null,
            $data["ordering"],
            $ranked ? $data["priority_groups"] : [],
            $ranked ? $data["within"] : null,
            $lottery ? $data["lottery_draw_at"] : null,
            $termWindow ? self::TERM_WINDOW : null,
        );
    }
    public function timedOffers(): bool
    {
        return $this->allocation === self::TIMED_OFFER;
    }
    /** Whether offers follow the term's published seat offer windows instead of this section's hours. */
    public function termWindow(): bool
    {
        return $this->offerWindow === self::TERM_WINDOW;
    }
    public function ranked(): bool
    {
        return $this->ordering === self::RANKED;
    }
    public function lottery(): bool
    {
        return $this->within === self::WITHIN_LOTTERY;
    }
    public function describe(): array
    {
        return [
            "enabled" => $this->enabled,
            "maximum_active" => $this->maximumActive,
            "ordering" => $this->ordering,
            "allocation" => $this->allocation,
        ] + ($this->offerHours === null ? [] : ["offer_hours" => $this->offerHours])
        + ($this->offerWindow === null ? [] : ["offer_window" => $this->offerWindow])
        + (!$this->ranked() ? [] : [
                "priority_groups" => array_map(self::group(...), $this->priorityGroups),
                "within" => $this->within,
            ])
        + ($this->lotteryDrawAt === null ? [] : ["lottery_draw_at" => $this->lotteryDrawAt]);
    }
    /** The ordering part of a policy; it cannot change while requests wait. */
    public static function orderingOf(array $policy): array
    {
        $ordering = array_intersect_key($policy, array_flip(self::ORDERING_KEYS));
        ksort($ordering);
        return $ordering;
    }
    /**
     * The student facts a request must record under this policy, by fact name, in a stable order.
     *
     * @return list<string>
     */
    public function facts(): array
    {
        $facts = [];
        foreach (self::FACTS as $criterion => $fact) {
            foreach ($this->priorityGroups as $group) {
                if (array_key_exists($criterion, $group)) {
                    $facts[] = $fact;
                    break;
                }
            }
        }
        return $facts;
    }
    /**
     * The one-based priority group these recorded facts place a request in: the first group whose every
     * criterion matches, or the final "everyone else" group. Unavailable facts (null) never match.
     */
    public function place(array $facts): int
    {
        foreach ($this->priorityGroups as $index => $group) {
            if (
                (!isset($group["program_ids"]) || in_array($facts["program_id"] ?? null, $group["program_ids"], true))
                && (!isset($group["minimum_earned_credits_milli"])
                    || (is_int($facts["earned_credits_milli"] ?? null)
                        && $facts["earned_credits_milli"] >= $group["minimum_earned_credits_milli"]))
                && (!isset($group["needed_for_degree"]) || ($facts["needed_for_degree"] ?? null) === true)
            ) {
                return $index + 1;
            }
        }
        return count($this->priorityGroups) + 1;
    }
    /** Strict shape for recorded placement facts under this policy; never accepts unknown keys. */
    public function validFacts(mixed $facts): bool
    {
        if (!is_array($facts) || array_is_list($facts) && $facts !== []) {
            return false;
        }
        $expected = $this->facts();
        if (in_array("needed_for_degree", $expected, true)) {
            $expected[] = "degree_requirements_version_id";
        }
        $keys = array_keys($facts);
        sort($keys);
        sort($expected);
        if ($keys !== $expected) {
            return false;
        }
        try {
            if (array_key_exists("program_id", $facts) && $facts["program_id"] !== null) {
                new EntityId($facts["program_id"]);
            }
            if (array_key_exists("degree_requirements_version_id", $facts)) {
                if ($facts["degree_requirements_version_id"] !== null) {
                    new EntityId($facts["degree_requirements_version_id"]);
                }
                if (($facts["degree_requirements_version_id"] === null) !== ($facts["needed_for_degree"] === null)) {
                    return false;
                }
            }
        } catch (\Throwable) {
            return false;
        }
        return (!array_key_exists("earned_credits_milli", $facts) || $facts["earned_credits_milli"] === null
                || (is_int($facts["earned_credits_milli"]) && $facts["earned_credits_milli"] >= 0
                    && $facts["earned_credits_milli"] <= 9_999_999))
        && (!array_key_exists("needed_for_degree", $facts)
                || in_array($facts["needed_for_degree"], [true, false, null], true));
    }
    /** The canonical UTC form a lottery draw time is recorded in, or null when the text is not one. */
    public static function drawTime(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $value)) {
            return null;
        }
        $at = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new \DateTimeZone("UTC"));
        return $at !== false && $at->format('Y-m-d\TH:i:s\Z') === $value ? $value : null;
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

    private static function validateOrdering(string $ordering, array $groups, ?string $within, ?string $drawAt): void
    {
        $invalid = static fn(string $message, string $field = "priority_groups") => new ValidationException([
            ["field" => $field, "message" => $message],
        ]);
        if ($ordering === self::FIFO) {
            if ($groups !== [] || $within !== null || $drawAt !== null) {
                throw $invalid("First-accepted ordering has no priority groups or lottery.");
            }
            return;
        }
        if ($ordering !== self::RANKED) {
            throw $invalid("Select first-accepted or ranked ordering.", "ordering");
        }
        if (!in_array($within, [self::WITHIN_FIFO, self::WITHIN_LOTTERY], true)) {
            throw $invalid("Order each priority group first-come or by lottery.", "within");
        }
        if (
            ($within === self::WITHIN_LOTTERY) !== ($drawAt !== null)
            || ($drawAt !== null && self::drawTime($drawAt) === null)
        ) {
            throw $invalid("A lottery needs one draw time.", "lottery_draw_at");
        }
        if (!array_is_list($groups) || count($groups) > self::MAXIMUM_GROUPS) {
            throw $invalid("Use up to five priority groups.");
        }
        if ($groups === [] && $within === self::WITHIN_FIFO) {
            throw $invalid("Add a priority group or choose a lottery; otherwise use first-accepted ordering.");
        }
        foreach ($groups as $group) {
            self::group($group);
        }
    }

    /** The canonical form of one staff-ranked group, or a validation refusal. */
    private static function group(mixed $group): array
    {
        $invalid = static fn(string $message) => new ValidationException([
            ["field" => "priority_groups", "message" => $message],
        ]);
        if (!is_array($group) || array_is_list($group)) {
            throw $invalid("Describe each priority group with a label and at least one student fact.");
        }
        $allowed = ["label", "program_ids", "minimum_earned_credits_milli", "needed_for_degree"];
        if (array_diff(array_keys($group), $allowed) !== [] || !array_key_exists("label", $group)) {
            throw $invalid("Describe each priority group with a label and at least one student fact.");
        }
        $label = $group["label"];
        if (
            !is_string($label) || !mb_check_encoding($label, "UTF-8") || trim($label) !== $label || $label === ""
            || mb_strlen($label) > 80 || preg_match('/[\x00-\x1f\x7f]/', $label)
        ) {
            throw $invalid("Give each priority group a label of up to eighty characters.");
        }
        $canonical = ["label" => $label];
        if (array_key_exists("program_ids", $group)) {
            $programs = $group["program_ids"];
            if (
                !is_array($programs) || !array_is_list($programs) || $programs === []
                || count($programs) > self::MAXIMUM_GROUP_PROGRAMS
            ) {
                throw $invalid("Choose one through twenty programs for a program group.");
            }
            try {
                $programs = array_map(static fn(mixed $id): string => new EntityId((string) $id)->value, $programs);
            } catch (\Throwable) {
                throw $invalid("Choose one through twenty programs for a program group.");
            }
            if (count(array_unique($programs)) !== count($programs)) {
                throw $invalid("Choose each program once.");
            }
            sort($programs, SORT_STRING);
            $canonical["program_ids"] = $programs;
        }
        if (array_key_exists("minimum_earned_credits_milli", $group)) {
            $credits = $group["minimum_earned_credits_milli"];
            if (!is_int($credits) || $credits < 1 || $credits > self::MAXIMUM_CREDITS_MILLI) {
                throw $invalid("Use an earned-credit minimum above zero and up to 999 credits.");
            }
            $canonical["minimum_earned_credits_milli"] = $credits;
        }
        if (array_key_exists("needed_for_degree", $group)) {
            if ($group["needed_for_degree"] !== true) {
                throw $invalid("Choose needed for degree only when the group uses it.");
            }
            $canonical["needed_for_degree"] = true;
        }
        if (count($canonical) === 1) {
            throw $invalid("Describe each priority group with a label and at least one student fact.");
        }
        return $canonical;
    }
}
