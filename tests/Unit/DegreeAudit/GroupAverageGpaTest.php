<?php

declare(strict_types=1);

namespace Tests\Unit\DegreeAudit;

use Domain\DegreeAudit\ValueObject\GroupAverageGpa;
use PHPUnit\Framework\TestCase;

final class GroupAverageGpaTest extends TestCase
{
    private const array SCALE = ['version_id' => 'scale-current'];

    private static function work(
        string $id,
        int $points,
        int $credits = 3000,
        string $scale = 'scale-current',
        bool $gpa = true,
        string $origin = 'institutional',
    ): array {
        return [
            'id' => $id,
            'credit_type' => $origin,
            'attempted_milli' => $credits,
            'quality_points_milli' => $gpa ? intdiv($credits * $points, 1000) : 0,
            'grade' => ['points_milli' => $points, 'counts_gpa' => $gpa, 'scale_version_id' => $scale],
        ];
    }

    private static function review(array $placements, array $candidates, array $work, int $minimum = 3000): array
    {
        return GroupAverageGpa::review(
            $minimum,
            $minimum,
            $placements,
            $candidates,
            array_column($work, null, 'id'),
            self::SCALE,
            [],
        );
    }

    public function testAMissingGradeOnAPlacedAttemptNeedsReview(): void
    {
        $work = [self::work('a', 4000)];
        $work[0]['grade'] = null;
        $result = self::review([[['a']]], ['a'], $work);
        self::assertSame(['unknown', 'grade_unknown'], [$result['status'], $result['reason']]);
    }

    public function testAGradeOnAnUnverifiedScaleIsNotCompared(): void
    {
        $work = [self::work('a', 4000, scale: 'scale-other')];
        $result = self::review([[['a']]], ['a'], $work);
        self::assertSame(['unknown', 'scale_unknown'], [$result['status'], $result['reason']]);
        $verified = GroupAverageGpa::review(3000, 3000, [[['a']]], ['a'], ['a' => $work[0]], self::SCALE, [
            'scale-other' => true,
        ]);
        self::assertSame('satisfied', $verified['status']);
    }

    public function testTiedAttemptsWithDifferentGradesNeedReviewButEqualOnesDoNot(): void
    {
        $work = [self::work('a', 4000), self::work('b', 2000)];
        $result = self::review([[['a'], ['b']]], ['a', 'b'], $work);
        self::assertSame(['unknown', 'alternatives_differ'], [$result['status'], $result['reason']]);
        $same = [self::work('a', 4000), self::work('b', 4000)];
        self::assertSame('satisfied', self::review([[['a'], ['b']]], ['a', 'b'], $same)['status']);
    }

    public function testALowPlacementIsOnlyAShortfallWhenNoEligibleGradeCouldMeetTheMinimum(): void
    {
        $work = [self::work('a', 2000), self::work('b', 4000)];
        $result = self::review([[['a']]], ['a', 'b'], $work);
        self::assertSame(['unknown', 'placement_dependent'], [$result['status'], $result['reason']]);
        self::assertSame(2000, $result['gpa_milli']);
        self::assertSame(4000, $result['best_possible_milli']);
        $low = [self::work('a', 2000), self::work('b', 2500)];
        $result = self::review([[['a']]], ['a', 'b'], $low);
        self::assertSame(['below_minimum', null], [$result['status'], $result['reason']]);
    }

    public function testTheAverageIsFlooredAtThreeDecimalsAndNeverRoundsUpToTheMinimum(): void
    {
        // (2.999 x 1 + 3.0 x 2) / 3 = 2.99966..., which must not display as or meet 3.000.
        $work = [self::work('a', 2999, 1000), self::work('b', 3000, 2000)];
        $result = self::review([[['a']], [['b']]], ['a', 'b'], $work);
        self::assertSame(2999, $result['gpa_milli']);
        self::assertSame('placement_dependent', $result['reason']);
    }

    public function testNonGpaGradesAreSkippedAndAnAllNonGpaPlacementIsNotEstablished(): void
    {
        $work = [self::work('a', 4000, gpa: false), self::work('b', 3500)];
        $result = self::review([[['a']], [['b']]], ['a', 'b'], $work);
        self::assertSame(['satisfied', 3500, 3000], [
            $result['status'], $result['gpa_milli'], $result['credits_milli'],
        ]);
        $result = self::review([[['a']]], ['a'], [$work[0]]);
        self::assertSame(['unknown', 'not_established', null], [
            $result['status'], $result['reason'], $result['best_possible_milli'],
        ]);
    }

    public function testNoCompletePlacementLeavesTheAverageUnevaluated(): void
    {
        $result = self::review([], [], []);
        self::assertSame('not_established', $result['reason']);
        $result = GroupAverageGpa::review(3000, 3000, null, [], [], self::SCALE, []);
        self::assertSame(['not_evaluated', 'placement_incomplete'], [$result['status'], $result['reason']]);
    }
}
