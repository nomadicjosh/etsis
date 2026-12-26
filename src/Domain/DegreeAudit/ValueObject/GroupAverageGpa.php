<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\ValueObject;

use Domain\Shared\EventSourcing\CorruptHistoryException;

/**
 * Minimum average GPA of the coursework placed in one current course group.
 *
 * The average uses the retained grade points and attempted credits of each placed attempt that counts
 * toward GPA, on the group's own grading publication. It never converts between scales, never guesses a
 * missing grade and never treats an undefined average as zero. A waiver places nothing, so it adds no
 * grade points; an approved substitute contributes its own retained grade. Transfer work counts only when the
 * degree's retained overall-GPA policy includes eligible transfer grades.
 */
final readonly class GroupAverageGpa
{
    public const string SATISFIED = 'satisfied';
    public const string BELOW_MINIMUM = 'below_minimum';
    public const string UNKNOWN = 'unknown';
    public const string NOT_EVALUATED = 'not_evaluated';

    /** Reasons an average cannot be decided; each is shown with its own explanation. */
    public const array REASONS = [
        'not_established',
        'grade_unknown',
        'scale_unknown',
        'alternatives_differ',
        'placement_dependent',
        'placement_incomplete',
    ];

    /**
     * @param int $requiredMilli Effective minimum after any approved reduction.
     * @param int $publishedMilli Minimum in the retained group publication.
     * @param list<list<list<string>>>|null $placements Work-id options of each placement in this group;
     *     null when no complete placement was established.
     * @param list<string> $candidates Every work id that could be placed in this group.
     * @param array<string,array<string,mixed>> $work Verified current work by id.
     * @param array<string,mixed>|null $scale The group's retained grading publication.
     * @param array<string,mixed> $identical Grading publications verified as identical to that scale.
     * @return array<string,mixed>
     */
    public static function review(
        int $requiredMilli,
        int $publishedMilli,
        #[\SensitiveParameter] ?array $placements,
        #[\SensitiveParameter] array $candidates,
        #[\SensitiveParameter] array $work,
        ?array $scale,
        array $identical,
        bool $includeTransfer = false,
    ): array {
        $result = [
            'required_milli' => $requiredMilli,
            'published_milli' => $publishedMilli,
            'adjusted' => $requiredMilli !== $publishedMilli,
            'status' => self::NOT_EVALUATED,
            'reason' => null,
            'gpa_milli' => null,
            'credits_milli' => null,
            'quality_points_milli' => null,
            'best_possible_milli' => null,
        ];
        if ($requiredMilli === 0) {
            return ['status' => 'not_required'] + $result;
        }
        if ($placements === null) {
            return ['reason' => 'placement_incomplete'] + $result;
        }
        $credits = 0;
        $quality = 0;
        $reason = null;
        foreach ($placements as $options) {
            $contributions = [];
            foreach ($options as $option) {
                $contribution = self::contribution($option, $work, $scale, $identical, $includeTransfer);
                if (is_string($contribution)) {
                    $reason ??= $contribution;
                    continue 2;
                }
                $contributions[implode(':', $contribution)] = $contribution;
            }
            if (count($contributions) !== 1) {
                // Tied attempts with different grades: the average depends on which attempt applies.
                $reason ??= 'alternatives_differ';
                continue;
            }
            [$c, $q] = array_values($contributions)[0];
            $credits += $c;
            $quality += $q;
        }
        $best = self::bestPossible($candidates, $work, $scale, $identical, $includeTransfer);
        $result['best_possible_milli'] = $best;
        if ($reason !== null) {
            return ['status' => self::UNKNOWN, 'reason' => $reason] + $result;
        }
        $totals = new GpaTotals($quality, $credits);
        $actual = $totals->milli();
        $result = [
            'gpa_milli' => $actual,
            'credits_milli' => $credits,
            'quality_points_milli' => $quality,
        ] + $result;
        if ($actual === null) {
            return ['status' => self::UNKNOWN, 'reason' => 'not_established'] + $result;
        }
        if ($actual >= $requiredMilli) {
            return ['status' => self::SATISFIED] + $result;
        }
        // No placement can average above its single best eligible grade, so a known best below the
        // minimum proves the group cannot meet it with current work.
        if ($best !== null && $best < $requiredMilli) {
            return ['status' => self::BELOW_MINIMUM] + $result;
        }
        return ['status' => self::UNKNOWN, 'reason' => 'placement_dependent'] + $result;
    }

    /**
     * @param list<string> $option
     * @return array{0:int,1:int}|string GPA credits and quality points, or the reason they are unknown.
     */
    private static function contribution(
        array $option,
        array $work,
        ?array $scale,
        array $identical,
        bool $includeTransfer,
    ): array|string {
        $credits = 0;
        $quality = 0;
        foreach ($option as $id) {
            $item = $work[$id] ?? throw new CorruptHistoryException();
            $grade = $item['grade'] ?? null;
            if (!is_array($grade)) {
                return 'grade_unknown';
            }
            if (!self::countsGpa($item, $grade, $includeTransfer)) {
                continue;
            }
            if (!self::comparable($grade, $scale, $identical)) {
                return 'scale_unknown';
            }
            $credits += (int) $item['attempted_milli'];
            $quality += (int) $item['quality_points_milli'];
        }
        return [$credits, $quality];
    }

    /** @param list<string> $candidates */
    private static function bestPossible(
        array $candidates,
        array $work,
        ?array $scale,
        array $identical,
        bool $includeTransfer,
    ): ?int {
        $best = null;
        foreach ($candidates as $id) {
            $item = $work[$id] ?? throw new CorruptHistoryException();
            $grade = $item['grade'] ?? null;
            if (!is_array($grade)) {
                return null;
            }
            if (!self::countsGpa($item, $grade, $includeTransfer)) {
                continue;
            }
            if (!self::comparable($grade, $scale, $identical) || !is_int($grade['points_milli'] ?? null)) {
                return null;
            }
            $best = max($best ?? 0, $grade['points_milli']);
        }
        return $best;
    }

    private static function countsGpa(array $item, array $grade, bool $includeTransfer): bool
    {
        return ($grade['counts_gpa'] ?? false) === true
        && (int) ($item['attempted_milli'] ?? 0) > 0
        && (($item['credit_type'] ?? null) !== 'transfer' || $includeTransfer);
    }

    private static function comparable(array $grade, ?array $scale, array $identical): bool
    {
        $version = $grade['scale_version_id'] ?? null;
        $expected = $scale['version_id'] ?? null;
        return is_string($version) && is_string($expected)
        && ($version === $expected || isset($identical[$version]));
    }
}
