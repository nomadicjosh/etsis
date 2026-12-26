<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\ValueObject;

use Domain\Shared\EventSourcing\CorruptHistoryException;

/**
 * Institutional credits earned after the most recent counted transfer award, by actual completion date.
 *
 * "The final N credits must be institutional" holds exactly when at least N institutional credits were
 * completed after the last transfer credit. The result is a range: institutional work completed on the same
 * day as that transfer award may or may not come after it, and tied repeat alternatives may choose different
 * awards. A missing completion date that matters returns no range, never a guessed order. Only earned awards
 * selected by the retained repeat-credit policy count; in-progress work has earned nothing yet.
 */
final readonly class FinalResidency
{
    /** Tied repeat choices enumerated before the range is reported as unknown. */
    private const int MAXIMUM_ALTERNATIVE_POOLS = 8;

    /**
     * @param list<PolicyAttempt> $attempts The attempts behind the overall credit calculation.
     * @return array{0:?int,1:?int} Minimum and maximum final institutional credits, or nulls when unknown.
     */
    public static function bounds(AcademicPolicyResult $overall, #[\SensitiveParameter] array $attempts): array
    {
        if ($overall->earnedMilli === null) {
            return [null, null];
        }
        $byId = [];
        foreach ($attempts as $attempt) {
            $byId[$attempt->id->value] = $attempt;
        }
        $fixed = [];
        $choices = [];
        foreach ($overall->creditPools as $pool) {
            $options = [];
            foreach ($pool['options'] as $option) {
                $items = [];
                foreach ($option['work_ids'] as $id) {
                    $attempt = $byId[$id] ?? throw new CorruptHistoryException();
                    if ($attempt->earnedMilli > 0) {
                        $items[] = [$attempt->origin, $attempt->earnedMilli, $attempt->completedOn];
                    }
                }
                $options[serialize($items)] = $items;
            }
            $options = array_values($options);
            if (count($options) === 1) {
                array_push($fixed, ...$options[0]);
            } else {
                $choices[] = $options;
            }
        }
        if (count($choices) > self::MAXIMUM_ALTERNATIVE_POOLS) {
            return [null, null];
        }
        $minimum = null;
        $maximum = null;
        foreach (self::combinations($choices) as $selected) {
            $range = self::range([...$fixed, ...$selected]);
            if ($range === null) {
                return [null, null];
            }
            $minimum = $minimum === null ? $range[0] : min($minimum, $range[0]);
            $maximum = $maximum === null ? $range[1] : max($maximum, $range[1]);
        }
        return [$minimum, $maximum];
    }

    /**
     * @param list<array{0:string,1:int,2:?string}> $items
     * @return array{0:int,1:int}|null
     */
    private static function range(array $items): ?array
    {
        $last = null;
        foreach ($items as [$origin, , $on]) {
            if ($origin !== 'transfer') {
                continue;
            }
            if ($on === null) {
                return null;
            }
            $last = $last === null ? $on : max($last, $on);
        }
        $after = 0;
        $sameDay = 0;
        foreach ($items as [$origin, $credits, $on]) {
            if ($origin !== 'institutional') {
                continue;
            }
            if ($last === null) {
                $after += $credits;
                continue;
            }
            if ($on === null) {
                return null;
            }
            if ($on > $last) {
                $after += $credits;
            } elseif ($on === $last) {
                $sameDay += $credits;
            }
        }
        return [$after, $after + $sameDay];
    }

    /**
     * @param list<list<list<array{0:string,1:int,2:?string}>>> $choices
     * @return \Generator<list<array{0:string,1:int,2:?string}>>
     */
    private static function combinations(array $choices): \Generator
    {
        if ($choices === []) {
            yield [];
            return;
        }
        $first = array_shift($choices);
        foreach ($first as $option) {
            foreach (self::combinations($choices) as $rest) {
                yield [...$option, ...$rest];
            }
        }
    }
}
