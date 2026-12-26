<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\ValueObject;

/**
 * What a retained progress summary still lacks, derived only from that frozen summary.
 *
 * Each entry is a code with numbers; views supply translated wording. No coursework, identities,
 * rule grammar or reasons enter the list, and nothing is recalculated or read.
 */
final readonly class UnmetRequirements
{
    public const int MAX_ITEMS = 200;

    /**
     * @param string $outcome The retained combined placement outcome.
     * @param list<array<string,mixed>> $components Summary components (label, minimums, groups).
     * @return list<array<string,mixed>>
     */
    public static function fromSummary(string $outcome, array $components): array
    {
        $items = [];
        $groupShortfall = false;
        foreach ($components as $index => $component) {
            foreach ($component['minimums'] ?? [] as $check) {
                $key = (string) ($check['key'] ?? '');
                $status = $check['status'] ?? null;
                if ($status === 'below_minimum') {
                    $required = (int) $check['required_milli'];
                    $observed = (int) $check['actual_maximum_milli'];
                    $items[] = [
                        'component' => $index,
                        'label' => $component['label'],
                        'kind' => 'minimum',
                        'key' => $key,
                        'required_milli' => $required,
                        'observed_milli' => $observed,
                        'shortfall_milli' => max(0, $required - $observed),
                    ];
                } elseif ($status === 'unknown') {
                    $items[] = [
                        'component' => $index,
                        'label' => $component['label'],
                        'kind' => 'minimum_unconfirmed',
                        'key' => $key,
                        'required_milli' => $check['required_milli'],
                    ];
                }
            }
            foreach ($component['groups'] ?? [] as $group) {
                $average = $group['average_gpa'] ?? null;
                if (is_array($average) && ($average['status'] ?? null) === 'below_minimum') {
                    $groupShortfall = true;
                    $items[] = [
                        'component' => $index,
                        'label' => $component['label'],
                        'kind' => 'group_gpa',
                        'group' => $group['name'],
                        'required_milli' => (int) $average['required_milli'],
                        'observed_milli' => (int) $average['gpa_milli'],
                        'best_possible_milli' => (int) $average['best_possible_milli'],
                    ];
                }
                $gaps = $group['gaps'] ?? null;
                if (!is_array($gaps)) {
                    continue;
                }
                $credits = (int) ($gaps['credit_shortfall_milli'] ?? 0);
                $courses = (int) ($gaps['course_shortfall'] ?? 0);
                if ($credits <= 0 && $courses <= 0) {
                    continue;
                }
                $groupShortfall = true;
                $items[] = [
                    'component' => $index,
                    'label' => $component['label'],
                    'kind' => 'group',
                    'group' => $group['name'],
                    'credit_shortfall_milli' => $credits,
                    'course_shortfall' => $courses,
                ];
            }
        }
        if ($outcome !== 'feasible' && !$groupShortfall) {
            $items[] = ['kind' => 'placement_unconfirmed', 'outcome' => $outcome];
        }
        return array_slice($items, 0, self::MAX_ITEMS);
    }
}
