<?php

declare(strict_types=1);

namespace Tests\Unit\DegreeAudit;

use Domain\DegreeAudit\Service\AcademicPolicyEvaluator;
use Domain\DegreeAudit\Service\AllocationCoverageReview;
use Domain\DegreeAudit\Service\AllocationGapAnalyzer;
use Domain\DegreeAudit\Service\CourseAllocationPlanner;
use Domain\DegreeAudit\Service\CourseMatchEvaluator;
use Domain\DegreeAudit\Service\GroupAllocationEvaluator;
use Domain\DegreeAudit\Service\RuleAllocationCompiler;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinitionV2;
use Domain\DegreeAudit\ValueObject\GroupCourseSequences;
use Domain\DegreeAudit\ValueObject\GroupCreditLimits;
use Domain\DegreeAudit\ValueObject\RequirementAdjustmentDefinition;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** Pass/fail and transfer credit limits within a group, and required course order, with fictional work. */
final class GroupCreditLimitsAndSequencesTest extends TestCase
{
    private const string SEQUENCE = '01J0000000000000000000SEQ1';

    private static function id(int $id): string
    {
        return str_pad((string) $id, 26, '0', STR_PAD_LEFT);
    }

    /** @param list<int> $courses */
    private function requirements(array $courses, int $credits = 0, int $count = 0, array $extra = []): array
    {
        $group = [
            'version_id' => self::id(210),
            'definition' => [
                'name' => 'Fictional major group',
                'requirement_type' => $credits > 0 ? 'credits' : 'courses',
                'min_credits_milli' => $credits,
                'min_courses' => $credits > 0 ? 0 : $count,
                'min_course_grade_points_milli' => null,
                'max_course_grade_points_milli' => 4000,
                'courses' => array_map(
                    fn(int $c): array => ['course_id' => self::id($c), 'version_id' => self::id(100 + $c)],
                    $courses,
                ),
                'rules' => [[
                    'id' => self::id(310),
                    'mode' => 'pool',
                    'minimum_courses' => 0,
                    'course_ids' => array_map(self::id(...), $courses),
                ]],
            ] + $extra,
            'course_details' => array_combine(
                array_map(self::id(...), $courses),
                array_map(fn(int $c): array => ['code' => 'FICT.' . $c, 'title' => 'Fictional course ' . $c], $courses),
            ),
        ];
        return [
            'definition' => ['policies' => [
                'repeat_credit' => 'highest_earned',
                'repeat_gpa' => 'all_eligible',
                'transfer_overall_gpa' => 'exclude',
                'group_reuse' => 'one_group',
            ]],
            'grade_scale' => ['version_id' => self::id(900)],
            'group_details' => [self::id(10) => $group],
        ];
    }

    private function effective(array $r): array
    {
        return [
            'groups' => array_map(static fn(array $g): array => $g['definition'], $r['group_details']),
            'waived_course_ids' => [],
            'substitutions' => [],
            'substitution_conflicts' => [],
        ];
    }

    private function work(
        int $id,
        int $course,
        bool $passFail = false,
        string $origin = 'institutional',
        int $credits = 3000,
    ): array {
        $countsGpa = !$passFail;
        return [
            'id' => self::id($id),
            'course_id' => self::id($course),
            'course_code' => 'FICT.' . $course,
            'course_title' => 'Fictional course ' . $course,
            'course_version_id' => self::id(100 + $course),
            'status' => 'A',
            'credit_type' => $origin,
            'attempted_milli' => $credits,
            'completed_milli' => $credits,
            'quality_points_milli' => $countsGpa ? intdiv($credits * 3000, 1000) : 0,
            'grade_recorded' => true,
            'completed_on' => null,
            'grade' => [
                'id' => self::id(900 + $id),
                'code' => $passFail ? 'P' : 'B',
                'points_milli' => $passFail ? 0 : 3000,
                'passes' => true,
                'counts_gpa' => $countsGpa,
                'scale_id' => self::id(899),
                'scale_version_id' => self::id(900),
            ],
        ];
    }

    private function evaluator(): GroupAllocationEvaluator
    {
        return new GroupAllocationEvaluator(
            new CourseMatchEvaluator(),
            new AcademicPolicyEvaluator(),
            new CourseAllocationPlanner(),
            new AllocationGapAnalyzer(),
            new RuleAllocationCompiler(new CourseMatchEvaluator()),
            new AllocationCoverageReview(),
        );
    }

    public function testCountingIsOrderIndependentAndCountsSingleCategoryCreditBeforeCreditThatIsBoth(): void
    {
        $caps = ['pass_fail' => 3000, 'transfer' => 3000];
        self::assertSame(
            ['counted' => 6000, 'pass_fail' => 3000, 'transfer' => 3000],
            GroupCreditLimits::count(9000, 3000, 3000, 3000, $caps)
        );
        // Credit that is both still uses the transfer limit, which single-category transfer credit filled.
        self::assertSame(
            ['counted' => 6000, 'pass_fail' => 0, 'transfer' => 6000],
            GroupCreditLimits::count(9000, 0, 6000, 3000, ['pass_fail' => 6000, 'transfer' => 6000])
        );
        self::assertSame(
            ['counted' => 9000, 'pass_fail' => 3000, 'transfer' => 6000],
            GroupCreditLimits::count(9000, 0, 3000, 3000, ['pass_fail' => 6000, 'transfer' => 6000])
        );
        self::assertSame(
            ['counted' => 7000, 'pass_fail' => 0, 'transfer' => 0],
            GroupCreditLimits::count(7000, 0, 0, 0, ['pass_fail' => 0, 'transfer' => null])
        );
        self::assertSame(
            ['counted' => 1000, 'pass_fail' => 0, 'transfer' => 1000],
            GroupCreditLimits::count(9000, 5000, 3000, 1000, ['pass_fail' => 0, 'transfer' => 1000])
        );
    }

    public function testPassFailCreditOverTheLimitDoesNotCountAndNamesTheBindingLimit(): void
    {
        $r = $this->requirements([1, 2, 3, 4], 9000, extra: [GroupCreditLimits::PASS_FAIL => 3000]);
        $work = [$this->work(1001, 1, true), $this->work(1002, 2, true), $this->work(1003, 3, true),
            $this->work(1004, 4)];
        $result = $this->evaluator()->evaluate($work, $r, $this->effective($r));
        self::assertSame('infeasible', $result['outcome']);
        $group = $result['groups'][0];
        // Three graded credits plus at most three pass/fail credits can count.
        self::assertSame(6000, $group['gaps']['credit_upper_bound_milli']);
        self::assertSame(3000, $group['gaps']['credit_shortfall_milli']);
        self::assertSame('limited', $group['credit_limits']['status']);
        self::assertSame([3000, 3000, false, 9000, null, null], array_values(
            array_intersect_key($group['credit_limits']['pass_fail'], array_flip([
                'limit_milli', 'published_milli', 'adjusted', 'eligible_milli', 'placed_milli', 'counted_milli',
            ])),
        ));
        self::assertArrayNotHasKey('transfer', $group['credit_limits']);
        // Without the limit the same work meets the group: the limit alone decided the outcome.
        $open = $this->requirements([1, 2, 3, 4], 9000);
        self::assertSame('feasible', $this->evaluator()->evaluate($work, $open, $this->effective($open))['outcome']);
        self::assertArrayNotHasKey('credit_limits', $this->evaluator()->evaluate(
            $work,
            $open,
            $this->effective($open),
        )['groups'][0]);
    }

    public function testPlacedPassFailSurplusIsReportedAsNotCountedWhileGradedWorkMeetsTheTotal(): void
    {
        $r = $this->requirements([1, 2, 3, 4, 5], 9000, extra: [GroupCreditLimits::PASS_FAIL => 3000]);
        $work = [$this->work(1001, 1, true), $this->work(1002, 2, true), $this->work(1004, 4),
            $this->work(1005, 5)];
        $result = $this->evaluator()->evaluate($work, $r, $this->effective($r));
        self::assertSame('feasible', $result['outcome']);
        $limits = $result['groups'][0]['credit_limits'];
        self::assertSame('surplus_not_counted', $limits['status']);
        self::assertSame(12000, $limits['placed_credits_milli']);
        self::assertSame(9000, $limits['counted_credits_milli']);
        self::assertSame([6000, 3000], [$limits['pass_fail']['placed_milli'], $limits['pass_fail']['counted_milli']]);
        self::assertSame(9000, $result['groups'][0]['coverage']['counted_credits_milli']);
        // The same evaluation twice gives the same placement and explanation.
        self::assertSame($result, $this->evaluator()->evaluate($work, $r, $this->effective($r)));
    }

    public function testApprovedRaiseCountsMoreAndKeepsThePublishedLimitVisible(): void
    {
        $r = $this->requirements([1, 2, 3, 4], 9000, extra: [GroupCreditLimits::PASS_FAIL => 3000]);
        $e = $this->effective($r);
        $e['groups'][self::id(10)][GroupCreditLimits::PASS_FAIL] = 6000;
        $work = [$this->work(1001, 1, true), $this->work(1002, 2, true), $this->work(1004, 4)];
        $result = $this->evaluator()->evaluate($work, $r, $e);
        self::assertSame('feasible', $result['outcome']);
        $entry = $result['groups'][0]['credit_limits']['pass_fail'];
        self::assertSame([6000, 3000, true], [$entry['limit_milli'], $entry['published_milli'], $entry['adjusted']]);
        self::assertSame('within', $result['groups'][0]['credit_limits']['status']);
        // An exception never lowers a published limit.
        $e['groups'][self::id(10)][GroupCreditLimits::PASS_FAIL] = 2000;
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $this->evaluator()->evaluate($work, $r, $e);
    }

    public function testTransferLimitKeepsInstitutionalCreditInFullAndIncludesTransferPassFailInBothLimits(): void
    {
        $r = $this->requirements([1, 2, 3], 6000, extra: [GroupCreditLimits::TRANSFER => 3000]);
        $transfers = [$this->work(1001, 1, origin: 'transfer'), $this->work(1002, 2, origin: 'transfer')];
        $short = $this->evaluator()->evaluate($transfers, $r, $this->effective($r));
        self::assertSame('infeasible', $short['outcome']);
        self::assertSame(3000, $short['groups'][0]['gaps']['credit_upper_bound_milli']);
        $met = $this->evaluator()->evaluate([...$transfers, $this->work(1003, 3)], $r, $this->effective($r));
        self::assertSame('feasible', $met['outcome']);
        self::assertSame(6000, $met['groups'][0]['credit_limits']['counted_credits_milli']);
        // A transfer pass/fail award uses up both limits at once.
        $both = $this->requirements([1, 2], 6000, extra: [
            GroupCreditLimits::PASS_FAIL => 3000, GroupCreditLimits::TRANSFER => 3000,
        ]);
        $result = $this->evaluator()->evaluate(
            [$this->work(1001, 1, true, 'transfer'), $this->work(1002, 2, origin: 'transfer')],
            $both,
            $this->effective($both),
        );
        self::assertSame('infeasible', $result['outcome']);
        self::assertSame(3000, $result['groups'][0]['gaps']['credit_upper_bound_milli']);
    }

    public function testTiedAttemptsThatDifferInGradingBasisNeedReviewInsteadOfAChosenCount(): void
    {
        $r = $this->requirements([1], 3000, extra: [GroupCreditLimits::PASS_FAIL => 0]);
        $result = $this->evaluator()->evaluate(
            [$this->work(1001, 1, true), $this->work(1002, 1)],
            $r,
            $this->effective($r),
        );
        self::assertSame('needs_review', $result['outcome']);
        self::assertContains('credit_limit_alternatives_differ', $result['issues']);
        self::assertSame([], $result['groups'][0]['placements']);
    }

    public function testDefinitionsKeepLimitsOptionalForCreditGroupsAndBelowTheTotalForPublication(): void
    {
        $base = $this->requirements([1, 2], 6000)['group_details'][self::id(10)]['definition'];
        $base['grade_scale_program_id'] = null;
        new CourseGroupDefinitionV2($base);
        foreach ([-1, '3.0', null, 10000000] as $invalid) {
            try {
                new CourseGroupDefinitionV2($base + [GroupCreditLimits::TRANSFER => $invalid]);
                self::fail('An invalid credit limit was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $courses = $base;
        $courses['requirement_type'] = 'courses';
        $courses['min_credits_milli'] = 0;
        $courses['min_courses'] = 1;
        $this->assertRejected(fn() => new CourseGroupDefinitionV2($courses + [GroupCreditLimits::PASS_FAIL => 0]));
        new CourseGroupDefinitionV2($base + [GroupCreditLimits::PASS_FAIL => 0])->assertPublishable();
        $this->assertRejected(fn() => new CourseGroupDefinitionV2($base + [GroupCreditLimits::PASS_FAIL => 6000])
            ->assertPublishable());
    }

    public function testSequenceDefinitionsNameGroupCoursesOnceWithoutLoops(): void
    {
        $base = $this->requirements([1, 2, 3], 6000)['group_details'][self::id(10)]['definition'];
        $base['grade_scale_program_id'] = null;
        $sequence = fn(string $id, int $first, int $then, bool $same = false): array => [
            'id' => $id,
            'first_course_id' => self::id($first),
            'then_course_id' => self::id($then),
            'same_term' => $same,
        ];
        new CourseGroupDefinitionV2($base + ['sequences' => [$sequence(self::SEQUENCE, 1, 2)]]);
        foreach (
            [
            [],
            [$sequence(self::SEQUENCE, 1, 9)],
            [$sequence(self::SEQUENCE, 1, 1)],
            [$sequence(self::SEQUENCE, 1, 2), $sequence('01J0000000000000000000SEQ2', 1, 2)],
            [$sequence(self::SEQUENCE, 1, 2), $sequence('01J0000000000000000000SEQ2', 2, 3),
                $sequence('01J0000000000000000000SEQ3', 3, 1)],
            [['id' => self::SEQUENCE, 'first_course_id' => self::id(1), 'then_course_id' => self::id(2)]],
            ] as $invalid
        ) {
            $this->assertRejected(fn() => new CourseGroupDefinitionV2($base + ['sequences' => $invalid]));
        }
    }

    private function sequenced(bool $sameTerm = false, int $count = 2): array
    {
        return $this->requirements([1, 2], count: $count, extra: ['sequences' => [[
            'id' => self::SEQUENCE,
            'first_course_id' => self::id(1),
            'then_course_id' => self::id(2),
            'same_term' => $sameTerm,
        ]]]);
    }

    private static function period(?string $term, ?string $starts, ?string $ends): array
    {
        return ['term_id' => $term === null ? null : self::id((int) $term), 'starts_on' => $starts, 'ends_on' => $ends];
    }

    public function testSecondCourseCountsOnlyAfterTheFirstWasCompletedInAnEarlierTerm(): void
    {
        $r = $this->sequenced();
        $work = [$this->work(1001, 1), $this->work(1002, 2)];
        $inOrder = [
            self::id(1001) => self::period('501', '2026-01-12', '2026-05-08'),
            self::id(1002) => self::period('502', '2026-08-24', '2026-12-11'),
        ];
        $result = $this->evaluator()->evaluate($work, $r, $this->effective($r), [], $inOrder);
        self::assertSame('feasible', $result['outcome']);
        self::assertSame('met', $result['groups'][0]['sequences'][0]['status']);
        self::assertSame(['FICT.1', 'FICT.2', false], [
            $result['groups'][0]['sequences'][0]['first_code'],
            $result['groups'][0]['sequences'][0]['then_code'],
            $result['groups'][0]['sequences'][0]['same_term'],
        ]);
        $reversed = [
            self::id(1001) => self::period('502', '2026-08-24', '2026-12-11'),
            self::id(1002) => self::period('501', '2026-01-12', '2026-05-08'),
        ];
        $result = $this->evaluator()->evaluate($work, $r, $this->effective($r), [], $reversed);
        self::assertSame('infeasible', $result['outcome']);
        self::assertSame('not_followed', $result['groups'][0]['sequences'][0]['status']);
        $records = array_column($result['records'], null, 'id');
        self::assertContains('sequence_not_followed', $records[self::id(1002)]['statuses']);
        self::assertNotContains('sequence_not_followed', $records[self::id(1001)]['statuses']);
        $review = array_column($result['groups'][0]['course_review'], null, 'course_id')[self::id(2)];
        self::assertSame('sequence_not_followed', $review['attempts'][0]['status']);
        // Without any completed first course the order is not followed either.
        $alone = $this->evaluator()->evaluate([$work[1]], $this->sequenced(count: 1), $this->effective(
            $this->sequenced(count: 1),
        ), [], $inOrder);
        self::assertSame('infeasible', $alone['outcome']);
        self::assertSame('not_followed', $alone['groups'][0]['sequences'][0]['status']);
    }

    public function testSameTermCountsOnlyWhenAllowedAndMissingOrOverlappingDatesStayInReview(): void
    {
        $work = [$this->work(1001, 1), $this->work(1002, 2)];
        $same = [
            self::id(1001) => self::period('501', '2026-01-12', '2026-05-08'),
            self::id(1002) => self::period('501', '2026-01-12', '2026-05-08'),
        ];
        $strict = $this->sequenced();
        $result = $this->evaluator()->evaluate($work, $strict, $this->effective($strict), [], $same);
        self::assertSame('infeasible', $result['outcome']);
        $allowed = $this->sequenced(true);
        $result = $this->evaluator()->evaluate($work, $allowed, $this->effective($allowed), [], $same);
        self::assertSame('feasible', $result['outcome']);
        self::assertSame('met', $result['groups'][0]['sequences'][0]['status']);
        foreach (
            [
            [self::id(1001) => $same[self::id(1001)]],
            [self::id(1001) => self::period('501', '2026-01-12', '2026-05-08'),
                self::id(1002) => self::period('502', '2026-05-01', '2026-08-01')],
            [
                self::id(1001) => self::period(null, null, null),
                self::id(1002) => self::period('502', '2026-08-24', null),
            ],
            ] as $periods
        ) {
            $result = $this->evaluator()->evaluate($work, $strict, $this->effective($strict), [], $periods);
            self::assertSame('needs_review', $result['outcome']);
            self::assertContains('sequence_order_unknown', $result['issues']);
            self::assertSame('needs_review', $result['groups'][0]['sequences'][0]['status']);
            self::assertSame([], $result['groups'][0]['placements']);
        }
    }

    public function testTransferAwardUsesItsActualCompletionAndSubstitutesStandInForTheFirstCourse(): void
    {
        $r = $this->sequenced(count: 1);
        $transfer = $this->work(1001, 1, origin: 'transfer');
        $periods = [
            self::id(1001) => self::period(null, '2025-09-01', '2025-12-15'),
            self::id(1002) => self::period('502', '2026-01-12', '2026-05-08'),
        ];
        $work = [$transfer, $this->work(1002, 2)];
        $result = $this->evaluator()->evaluate($work, $r, $this->effective($r), [], $periods);
        self::assertSame('met', $result['groups'][0]['sequences'][0]['status']);
        $e = $this->effective($r);
        $e['substitutions'][self::id(1)] = ['course_id' => self::id(3), 'version_id' => self::id(103)];
        $periods[self::id(1003)] = $periods[self::id(1001)];
        unset($periods[self::id(1001)]);
        $result = $this->evaluator()->evaluate([$this->work(1003, 3), $this->work(1002, 2)], $r, $e, [], $periods);
        self::assertSame('met', $result['groups'][0]['sequences'][0]['status']);
    }

    public function testApprovedSequenceWaiverOrFirstCourseWaiverLetsTheSecondCourseCount(): void
    {
        $r = $this->sequenced(count: 1);
        $work = [$this->work(1002, 2)];
        $e = $this->effective($r);
        $e['groups'][self::id(10)]['sequence:' . self::SEQUENCE] = 0;
        $result = $this->evaluator()->evaluate($work, $r, $e);
        self::assertSame('feasible', $result['outcome']);
        self::assertSame('waived', $result['groups'][0]['sequences'][0]['status']);
        $e = $this->effective($r);
        $e['waived_course_ids'] = [self::id(1)];
        $result = $this->evaluator()->evaluate($work, $r, $e);
        self::assertSame('feasible', $result['outcome']);
        self::assertSame('waived', $result['groups'][0]['sequences'][0]['status']);
    }

    public function testExceptionGrammarRaisesLimitsAndWaivesSequencesButNeverLowersALimit(): void
    {
        $base = ['kind' => 'minimum', 'group_id' => self::id(10), 'group_version_id' => self::id(210)];
        new RequirementAdjustmentDefinition($base + [
            'minimum' => GroupCreditLimits::PASS_FAIL, 'original_milli' => 0, 'required_milli' => 3000,
        ]);
        $waiver = new RequirementAdjustmentDefinition($base + [
            'minimum' => 'sequence:' . self::SEQUENCE, 'original_milli' => 1000, 'required_milli' => 0,
        ]);
        self::assertSame('minimum:' . self::id(10) . ':sequence:' . self::SEQUENCE, $waiver->key());
        foreach (
            [
            ['minimum' => GroupCreditLimits::PASS_FAIL, 'original_milli' => 3000, 'required_milli' => 3000],
            ['minimum' => GroupCreditLimits::TRANSFER, 'original_milli' => 3000, 'required_milli' => 2000],
            ['minimum' => 'sequence:' . self::SEQUENCE, 'original_milli' => 1000, 'required_milli' => 500],
            ['minimum' => 'sequence:not-an-identity', 'original_milli' => 1000, 'required_milli' => 0],
            ] as $invalid
        ) {
            $this->assertRejected(fn() => new RequirementAdjustmentDefinition($base + $invalid));
        }
        $this->assertRejected(fn() => new RequirementAdjustmentDefinition([
            'kind' => 'minimum', 'group_id' => null, 'group_version_id' => null,
            'minimum' => GroupCreditLimits::PASS_FAIL, 'original_milli' => 0, 'required_milli' => 3000,
        ]));
    }

    public function testReaderValidatorsRejectUnexpectedExplanations(): void
    {
        $limits = ['status' => 'within', 'pass_fail' => [
            'limit_milli' => 3000, 'published_milli' => 3000, 'adjusted' => false, 'eligible_milli' => 0,
            'placed_milli' => 0, 'counted_milli' => 0,
        ]];
        self::assertSame($limits, GroupCreditLimits::explanation($limits));
        $limits['pass_fail']['adjusted'] = true;
        $this->assertCorrupt(fn() => GroupCreditLimits::explanation($limits));
        $row = ['id' => self::SEQUENCE, 'first_code' => 'FICT.1', 'first_title' => 'One', 'then_code' => 'FICT.2',
            'then_title' => 'Two', 'same_term' => false, 'status' => 'met'];
        self::assertSame([$row], GroupCourseSequences::explanations([$row]));
        $this->assertCorrupt(fn() => GroupCourseSequences::explanations([['status' => 'met'] + $row + ['x' => 1]]));
    }

    private function assertRejected(callable $run): void
    {
        try {
            $run();
            self::fail('An invalid definition was accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
    }

    private function assertCorrupt(callable $run): void
    {
        try {
            $run();
            self::fail('An unexpected explanation was accepted.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertTrue(true);
        }
    }
}
