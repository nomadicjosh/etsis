<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Service;

use Domain\DegreeAudit\Exception\AllocationBudgetExhaustedException;
use Domain\DegreeAudit\ValueObject\AllocationProblem;
use Domain\DegreeAudit\ValueObject\GroupCreditLimits;
use JsonException;

/**
 * @internal One bounded search invocation. No application state, I/O or shared cache.
 * @phpstan-import-type CoursePlacement from \Domain\DegreeAudit\ValueObject\AllocationResult
 */
final class AllocationSearch
{
    private int $steps = 0;
    private readonly bool $multipleGroups;
    /** @var array<string,true> */
    private array $failed = [];
    /** @var array<string,array<string,mixed>> */
    private array $groups = [];
    /** @var array<string,array<string,array<string,int>>> */
    private array $last = [];
    /** @var array<int,array<string,int>> */
    private array $remainingCredits = [];
    /** @var array<int,array<string,int>> */
    private array $remainingCourses = [];
    /** @var array<string,array<string,array<string,int>>> Optimistic per-rule target maxima. */
    private array $targetCredits = [];
    /** @var array<string,array<string,int>> */
    private array $ruleCaps = [];

    public function __construct(
        private readonly AllocationProblem $problem,
        private readonly int $maximumSteps,
    ) {
        $this->multipleGroups = $problem->sharing?->permitsMultipleGroups() ?? false;
    }

    /**
     * @return list<CoursePlacement>|null
     * @throws AllocationBudgetExhaustedException
     * @throws JsonException
     */
    public function run(): ?array
    {
        $state = [];
        $waived = array_fill_keys($this->problem->waivedCourseIds, true);
        foreach ($this->problem->groups as $group) {
            $id = $group["id"];
            $this->groups[$id] = $group + ["waived" => $waived];
            $state[$id] = ["credits" => 0, "targets" => []];
            foreach ($group['rules'] as $rule) {
                $this->ruleCaps[$id][$rule['id']] = $rule['minimum_credits_milli'] ?? 0;
            }
        }
        $count = count($this->problem->courses);
        $credits = array_fill_keys(array_keys($this->groups), 0);
        $courses = $credits;
        $this->remainingCredits[$count] = $credits;
        $this->remainingCourses[$count] = $courses;
        for ($i = $count - 1; $i >= 0; $i--) {
            $byGroup = [];
            foreach ($this->problem->courses[$i]["choices"] as $choice) {
                $this->spend();
                $g = $choice["group_id"];
                $target = $choice["target_course_id"];
                foreach ($this->problem->ruleCredits($choice) as $rule => $amount) {
                    $this->spend();
                    $this->last[$g][$rule][$target] ??= $i;
                    $this->targetCredits[$g][$rule][$target] = max(
                        $this->targetCredits[$g][$rule][$target] ?? 0,
                        min($this->ruleCaps[$g][$rule], $amount),
                    );
                }
                $byGroup[$g] = max($byGroup[$g] ?? 0, $choice["credits_milli"]);
            }
            foreach ($byGroup as $g => $maximum) {
                $required = $this->groups[$g]["min_credits_milli"];
                $credits[$g] = min($required, $credits[$g] + min($required, $maximum));
                $courses[$g]++;
            }
            $this->remainingCredits[$i] = $credits;
            $this->remainingCourses[$i] = $courses;
        }
        return $this->search(0, $state, []);
    }

    public function steps(): int
    {
        return $this->steps;
    }

    /**
     * @param array<string,array{credits:int,targets:array<string,array<string,int>>}> $state
     * @param list<CoursePlacement> $placements
     * @return list<CoursePlacement>|null
     * @throws AllocationBudgetExhaustedException
     * @throws JsonException
     */
    private function search(int $index, array $state, array $placements): ?array
    {
        $this->spend();
        $complete = true;
        foreach ($this->groups as $id => $group) {
            if (!$this->met($group, $state[$id])) {
                $complete = false;
                break;
            }
        }
        if ($complete) {
            return $placements;
        }
        if ($index >= count($this->problem->courses) || !$this->possible($index, $state)) {
            return null;
        }
        $keyState = $state;
        foreach ($keyState as &$g) {
            ksort($g["targets"], SORT_STRING);
        }
        unset($g);
        $key = hash("sha256", json_encode([$index, $keyState], JSON_THROW_ON_ERROR));
        if (isset($this->failed[$key])) {
            return null;
        }
        $course = $this->problem->courses[$index];
        foreach ($course["choices"] as $position => $choice) {
            $this->spend();
            $g = $choice["group_id"];
            $target = $choice["target_course_id"];
            if (isset($state[$g]["targets"][$target]) || $this->met($this->groups[$g], $state[$g])) {
                continue;
            }
            $next = $state;
            $contributions = $this->problem->ruleCredits($choice);
            foreach ($contributions as $rule => &$amount) {
                $this->spend();
                $amount = min($this->ruleCaps[$g][$rule], $amount);
            }
            unset($amount);
            ksort($contributions, SORT_STRING);
            $next[$g]["targets"][$target] = $contributions;
            $next[$g] = $this->credit($g, $next[$g], $choice);
            $assigned = $placements;
            $assigned[] = ["course_id" => $course["course_id"]] + $choice;
            $found = !$this->multipleGroups
            ? $this->search($index + 1, $next, $assigned)
            : $this->shared($index, $position + 1, $next, $assigned, [$g]);
            if ($found !== null) {
                return $found;
            }
        }
        $found = $this->search($index + 1, $state, $placements);
        if ($found === null) {
            $this->failed[$key] = true;
        }
        return $found;
    }

    /** Extend one resource within its permitted sharing scope, then advance to the next course.
     * @param array<string,array{credits:int,targets:array<string,array<string,int>>}> $state
     * @param list<CoursePlacement> $placements
     * @param list<string> $usedGroups
     * @return list<CoursePlacement>|null
     * @throws AllocationBudgetExhaustedException
     * @throws JsonException
     */
    private function shared(int $index, int $start, array $state, array $placements, array $usedGroups): ?array
    {
        $this->spend();
        $course = $this->problem->courses[$index];
        for ($i = $start; $i < count($course['choices']); $i++) {
            $this->spend();
            $choice = $course['choices'][$i];
            $g = $choice['group_id'];
            $target = $choice['target_course_id'];
            if (
                !$this->problem->permits($usedGroups, $g) || isset($state[$g]['targets'][$target]) ||
                $this->met($this->groups[$g], $state[$g])
            ) {
                continue;
            }
            $next = $state;
            $contributions = $this->problem->ruleCredits($choice);
            foreach ($contributions as $rule => &$amount) {
                $this->spend();
                $amount = min($this->ruleCaps[$g][$rule], $amount);
            }
            unset($amount);
            ksort($contributions, SORT_STRING);
            $next[$g]['targets'][$target] = $contributions;
            $next[$g] = $this->credit($g, $next[$g], $choice);
            $assigned = $placements;
            $assigned[] = ['course_id' => $course['course_id']] + $choice;
            $found = $this->shared($index, $i + 1, $next, $assigned, [...$usedGroups, $g]);
            if ($found !== null) {
                return $found;
            }
        }
        return $this->search($index + 1, $state, $placements);
    }

    /**
     * Add one choice's credit to a group's state. Surplus cannot affect feasibility, so totals stop at the
     * group minimum; actual awarded amounts remain in the returned evidence. A group with credit limits keeps
     * its category totals so capped credit is counted the same way whatever order work is placed in.
     * @param array<string,mixed> $state
     * @param array<string,mixed> $choice
     * @return array<string,mixed>
     */
    private function credit(string $g, array $state, #[\SensitiveParameter] array $choice): array
    {
        $required = $this->groups[$g]["min_credits_milli"];
        $caps = $this->groups[$g]["credit_limits"] ?? null;
        if ($caps === null) {
            $state["credits"] = min($required, $state["credits"] + min($required, $choice["credits_milli"]));
            return $state;
        }
        $limited = $choice["limited_credits_milli"];
        $sums = $state["limited"] ?? ["ordinary" => 0, "pass_fail" => 0, "transfer" => 0, "both" => 0];
        $ordinary = $choice["credits_milli"] - $limited["pass_fail"] - $limited["transfer"] - $limited["both"];
        // Each category stops where more of it could not change whether the group is met.
        $sums["ordinary"] = min($required, $sums["ordinary"] + $ordinary);
        $sums["pass_fail"] = min(
            $required,
            $caps["pass_fail"] ?? $required,
            $sums["pass_fail"] + $limited["pass_fail"],
        );
        $sums["transfer"] = min($required, $caps["transfer"] ?? $required, $sums["transfer"] + $limited["transfer"]);
        $sums["both"] = min(
            $required,
            $caps["pass_fail"] ?? $required,
            $caps["transfer"] ?? $required,
            $sums["both"] + $limited["both"],
        );
        $state["limited"] = $sums;
        $state["credits"] = min($required, GroupCreditLimits::count(
            $sums["ordinary"] + $sums["pass_fail"] + $sums["transfer"] + $sums["both"],
            $sums["pass_fail"],
            $sums["transfer"],
            $sums["both"],
            $caps,
        )["counted"]);
        return $state;
    }

    /**
     * @param array<string,mixed> $group
     * @param array{credits:int,targets:array<string,array<string,int>>} $state
     */
    private function met(array $group, array $state): bool
    {
        $this->spend();
        if (
            $state["credits"] < $group["min_credits_milli"] ||
            count($state["targets"]) < $group["min_courses"]
        ) {
            return false;
        }
        foreach ($group["rules"] as $rule) {
            $this->spend();
            if ($rule["mode"] === "pool") {
                continue;
            }
            $covered = 0;
            $credits = 0;
            $requiredCredits = $rule["minimum_credits_milli"] ?? 0;
            foreach ($rule["course_ids"] as $target) {
                $this->spend();
                if (isset($state["targets"][$target][$rule["id"]])) {
                    $covered++;
                    $credits = min(
                        $requiredCredits,
                        $credits + min($requiredCredits, $state["targets"][$target][$rule["id"]]),
                    );
                } elseif ($rule["mode"] === "all" && !isset($group["waived"][$target])) {
                    return false;
                }
            }
            if ($rule["mode"] === "choose" && $covered < $rule["minimum_courses"]) {
                return false;
            }
            if ($rule["mode"] === "credits" && $credits < $requiredCredits) {
                return false;
            }
        }
        return true;
    }

    /** @param array<string,array{credits:int,targets:array<string,array<string,int>>}> $state */
    private function possible(int $index, array $state): bool
    {
        foreach ($this->groups as $id => $group) {
            $this->spend();
            if (
                $state[$id]["credits"] + $this->remainingCredits[$index][$id] < $group["min_credits_milli"] ||
                count($state[$id]["targets"]) + $this->remainingCourses[$index][$id] < $group["min_courses"]
            ) {
                return false;
            }
            foreach ($group["rules"] as $rule) {
                $this->spend();
                if ($rule["mode"] === "pool") {
                    continue;
                }
                $possible = 0;
                $credits = 0;
                $requiredCredits = $rule["minimum_credits_milli"] ?? 0;
                foreach ($rule["course_ids"] as $target) {
                    $this->spend();
                    $placed = isset($state[$id]['targets'][$target]);
                    $available = $placed
                    ? isset($state[$id]['targets'][$target][$rule['id']])
                    : ($this->last[$id][$rule['id']][$target] ?? -1) >= $index;
                    if ($available) {
                        $possible++;
                        $amount = $placed
                        ? $state[$id]["targets"][$target][$rule["id"]]
                        : ($this->targetCredits[$id][$rule["id"]][$target] ?? 0);
                        $credits = min($requiredCredits, $credits + min($requiredCredits, $amount));
                    } elseif ($rule["mode"] === "all" && !isset($group["waived"][$target])) {
                        return false;
                    }
                }
                if ($rule["mode"] === "choose" && $possible < $rule["minimum_courses"]) {
                    return false;
                }
                if ($rule["mode"] === "credits" && $credits < $requiredCredits) {
                    return false;
                }
            }
        }
        return true;
    }

    private function spend(): void
    {
        if ($this->steps >= $this->maximumSteps) {
            throw new AllocationBudgetExhaustedException();
        }
        $this->steps++;
    }
}
