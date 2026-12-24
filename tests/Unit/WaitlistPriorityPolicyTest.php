<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Registration\Waitlist\SectionWaitlist;
use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

/** Ranked priority groups and lottery ordering: fictional programs and thresholds only. */
final class WaitlistPriorityPolicyTest extends TestCase
{
    private function ranked(array $groups, string $within = WaitlistPolicy::WITHIN_FIFO, ?string $drawAt = null): array
    {
        return [
            "enabled" => true,
            "maximum_active" => 20,
            "ordering" => WaitlistPolicy::RANKED,
            "allocation" => WaitlistPolicy::OLDEST,
            "priority_groups" => $groups,
            "within" => $within,
        ] + ($drawAt === null ? [] : ["lottery_draw_at" => $drawAt]);
    }

    private function refused(callable $run): void
    {
        try {
            $run();
            self::fail("An invalid ranked waitlist policy was accepted.");
        } catch (ValidationException) {
            self::assertTrue(true);
        }
    }

    public function testFirstAcceptedPoliciesKeepTheirOriginalShapeAndHash(): void
    {
        $original = ["enabled" => true, "maximum_active" => 5, "ordering" => "accepted_fifo",
            "allocation" => "oldest_may_register"];
        self::assertSame($original, WaitlistPolicy::from($original)->describe());
        self::assertSame(
            WaitlistPolicy::hash($original),
            WaitlistPolicy::hash(WaitlistPolicy::from($original)->describe()),
        );
        self::assertSame([], WaitlistPolicy::from($original)->facts());
        $this->refused(fn() => WaitlistPolicy::from($original + ["within" => "fifo"]));
    }

    public function testRankedGroupsAreCanonicalAndPlaceByTheFirstMatchingGroup(): void
    {
        $psychology = EntityId::generate()->value;
        $history = EntityId::generate()->value;
        $programs = [$psychology, $history];
        $policy = WaitlistPolicy::from($this->ranked([
            ["label" => "Majors", "program_ids" => $programs],
            ["minimum_earned_credits_milli" => 60000, "label" => "Upper division"],
            ["label" => "Needed majors", "needed_for_degree" => true, "program_ids" => [$history]],
        ]));
        sort($programs);
        self::assertSame($programs, $policy->describe()["priority_groups"][0]["program_ids"]);
        self::assertSame(["program_id", "earned_credits_milli", "needed_for_degree"], $policy->facts());
        $facts = static fn(?string $program, ?int $credits, ?bool $needed): array => [
            "program_id" => $program,
            "earned_credits_milli" => $credits,
            "needed_for_degree" => $needed,
            "degree_requirements_version_id" => $needed === null ? null : EntityId::generate()->value,
        ];
        self::assertSame(1, $policy->place($facts($history, 0, true)));
        self::assertSame(2, $policy->place($facts(null, 60000, false)));
        self::assertSame(4, $policy->place($facts(null, 59999, true)));
        self::assertSame(4, $policy->place($facts(null, null, null)));
        self::assertTrue($policy->validFacts($facts(null, null, null)));
        self::assertFalse($policy->validFacts(["program_id" => null]));
        self::assertFalse($policy->validFacts($facts("not-an-id", 1, true)));
        $mismatch = $facts(null, 1, true);
        $mismatch["degree_requirements_version_id"] = null;
        self::assertFalse($policy->validFacts($mismatch));
        self::assertSame($policy->describe(), WaitlistPolicy::from($policy->describe())->describe());
    }

    public function testInvalidGroupsAndLotteriesAreRefused(): void
    {
        $program = EntityId::generate()->value;
        $this->refused(fn() => WaitlistPolicy::from($this->ranked([["label" => "Nothing"]])));
        $this->refused(fn() => WaitlistPolicy::from($this->ranked([["label" => "", "needed_for_degree" => true]])));
        $this->refused(fn() => WaitlistPolicy::from($this->ranked([["label" => "X", "needed_for_degree" => false]])));
        $this->refused(fn() => WaitlistPolicy::from($this->ranked([["label" => "X", "program_ids" => []]])));
        $this->refused(fn() => WaitlistPolicy::from($this->ranked([
            ["label" => "X", "program_ids" => [$program, $program]],
        ])));
        $this->refused(fn() => WaitlistPolicy::from($this->ranked([
            ["label" => "X", "minimum_earned_credits_milli" => 0],
        ])));
        $this->refused(fn() => WaitlistPolicy::from($this->ranked([
            ["label" => "X", "needed_for_degree" => true, "secret" => "no"],
        ])));
        $this->refused(fn() => WaitlistPolicy::from($this->ranked(array_fill(
            0,
            6,
            ["label" => "X", "needed_for_degree" => true],
        ))));
        // First-come within no groups is first-accepted ordering; a lottery needs exactly one valid draw time.
        $this->refused(fn() => WaitlistPolicy::from($this->ranked([])));
        $this->refused(fn() => WaitlistPolicy::from($this->ranked([], WaitlistPolicy::WITHIN_LOTTERY)));
        $this->refused(fn() => WaitlistPolicy::from(
            $this->ranked([], WaitlistPolicy::WITHIN_LOTTERY, "2026-02-30T10:00:00Z"),
        ));
        $lottery = WaitlistPolicy::from($this->ranked([], WaitlistPolicy::WITHIN_LOTTERY, "2026-08-01T16:00:00Z"));
        self::assertTrue($lottery->lottery());
        self::assertSame(1, $lottery->place([]));
    }

    public function testTheRecordedSeedReproducesTheDrawOrder(): void
    {
        $entries = array_map(static fn(): string => EntityId::generate()->value, range(1, 12));
        $seed = bin2hex(random_bytes(32));
        $order = SectionWaitlist::drawOrder($seed, $entries);
        $shuffled = $entries;
        shuffle($shuffled);
        self::assertSame($order, SectionWaitlist::drawOrder($seed, $shuffled));
        $sorted = $order;
        sort($sorted);
        $original = $entries;
        sort($original);
        self::assertSame($original, $sorted);
        self::assertNotSame($order, SectionWaitlist::drawOrder(bin2hex(random_bytes(32)), $entries));
        self::assertSame([], SectionWaitlist::drawOrder($seed, []));
    }
}
