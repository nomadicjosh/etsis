<?php

declare(strict_types=1);

namespace Tests\Unit\DegreeAudit;

use Domain\AcademicRecord\ValueObject\GradeSnapshot;
use Domain\DegreeAudit\Service\AcademicPolicyEvaluator;
use Domain\DegreeAudit\Service\DegreeMinimumEvaluator;
use Domain\DegreeAudit\ValueObject\AcademicGpaScope;
use Domain\DegreeAudit\ValueObject\AuditCalculationPolicy;
use Domain\DegreeAudit\ValueObject\FinalResidency;
use Domain\DegreeAudit\ValueObject\PolicyAttempt;
use Domain\DegreeAudit\ValueObject\RepeatAttemptOrder;
use Domain\DegreeAudit\ValueObject\RepeatCreditPolicy;
use Domain\DegreeAudit\ValueObject\RepeatGpaPolicy;
use Domain\DegreeAudit\ValueObject\TransferGpaPolicy;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class FinalResidencyTest extends TestCase
{
    private static function id(int $i): EntityId
    {
        return new EntityId(str_pad((string) $i, 26, '0', STR_PAD_LEFT));
    }

    private function attempt(
        int $id,
        string $origin,
        ?string $completed,
        int $course = 0,
        int $credits = 3000,
        bool $graded = true,
    ): PolicyAttempt {
        $grade = $graded ? new GradeSnapshot([
            'id' => self::id(1000 + $id)->value,
            'code' => 'A',
            'points_milli' => 4000,
            'passes' => true,
            'counts_gpa' => true,
            'scale_id' => self::id(99)->value,
            'scale_version_id' => self::id(100)->value,
        ]) : null;
        return new PolicyAttempt(
            self::id($id),
            self::id($course === 0 ? 500 + $id : $course),
            $origin,
            'A',
            $credits,
            $graded ? $credits : 0,
            $graded ? intdiv($credits * 4000, 1000) : 0,
            $graded,
            $grade,
            completedOn: $completed,
        );
    }

    /** @param list<PolicyAttempt> $attempts */
    private function bounds(array $attempts): array
    {
        $policy = new AuditCalculationPolicy(
            RepeatCreditPolicy::HighestEarned,
            RepeatGpaPolicy::AllEligible,
            TransferGpaPolicy::Exclude,
            self::id(100),
            RepeatAttemptOrder::AcademicPeriod,
        );
        return FinalResidency::bounds(new AcademicPolicyEvaluator()->evaluate($attempts, $policy), $attempts);
    }

    public function testOnlyInstitutionalCreditsCompletedAfterTheLastTransferCount(): void
    {
        self::assertSame([6000, 6000], $this->bounds([
            $this->attempt(1, 'institutional', '2025-05-10'),
            $this->attempt(2, 'transfer', '2025-12-15'),
            $this->attempt(3, 'institutional', '2026-05-10'),
            $this->attempt(4, 'institutional', '2026-12-10'),
        ]));
    }

    public function testWithoutTransferWorkEveryInstitutionalCreditCountsEvenWithoutDates(): void
    {
        self::assertSame([6000, 6000], $this->bounds([
            $this->attempt(1, 'institutional', null),
            $this->attempt(2, 'institutional', '2026-05-10'),
        ]));
    }

    public function testSameDayInstitutionalWorkIsARangeRatherThanAGuessedOrder(): void
    {
        self::assertSame([3000, 6000], $this->bounds([
            $this->attempt(1, 'transfer', '2026-05-10'),
            $this->attempt(2, 'institutional', '2026-05-10'),
            $this->attempt(3, 'institutional', '2026-12-10'),
        ]));
    }

    public function testAMissingDateThatAffectsTheOrderIsUnknown(): void
    {
        self::assertSame([null, null], $this->bounds([
            $this->attempt(1, 'transfer', null),
            $this->attempt(2, 'institutional', '2026-12-10'),
        ]));
        self::assertSame([null, null], $this->bounds([
            $this->attempt(1, 'transfer', '2026-05-10'),
            $this->attempt(2, 'institutional', null),
        ]));
    }

    public function testInProgressWorkHasEarnedNothingYet(): void
    {
        self::assertSame([0, 0], $this->bounds([
            $this->attempt(1, 'transfer', '2026-05-10'),
            $this->attempt(2, 'institutional', null, graded: false),
        ]));
    }

    public function testTiedRepeatAwardsFromDifferentOriginsGiveTheFullRange(): void
    {
        // The same course earned at the institution after the transfer date and as an equal transfer award later.
        self::assertSame([0, 3000], $this->bounds([
            $this->attempt(1, 'institutional', '2026-01-10', course: 700),
            $this->attempt(2, 'transfer', '2026-06-10', course: 700),
            $this->attempt(3, 'transfer', '2025-06-10'),
        ]));
    }

    public function testTheMinimumCheckUsesTheRangeAndIsOptional(): void
    {
        $policy = new AuditCalculationPolicy(
            RepeatCreditPolicy::HighestEarned,
            RepeatGpaPolicy::AllEligible,
            TransferGpaPolicy::Exclude,
            self::id(100),
            RepeatAttemptOrder::AcademicPeriod,
        );
        $attempts = [
            $this->attempt(1, 'transfer', '2026-05-10'),
            $this->attempt(2, 'institutional', '2026-05-10'),
            $this->attempt(3, 'institutional', '2026-12-10'),
        ];
        $engine = new AcademicPolicyEvaluator();
        $overall = $engine->evaluate($attempts, $policy);
        $institutional = $engine->evaluate($attempts, $policy, AcademicGpaScope::Institutional);
        $minimums = [
            'min_credits_milli' => 9000,
            'min_resident_milli' => 0,
            'min_cumulative_gpa_milli' => null,
            'min_overall_gpa_milli' => null,
        ];
        $evaluator = new DegreeMinimumEvaluator();
        self::assertCount(4, $evaluator->evaluate($overall, $institutional, $minimums));
        $bounds = FinalResidency::bounds($overall, $attempts);
        foreach ([3000 => 'satisfied', 4500 => 'unknown', 7000 => 'below_minimum'] as $required => $status) {
            $rows = $evaluator->evaluate(
                $overall,
                $institutional,
                $minimums + ['min_final_resident_milli' => $required],
                $bounds,
            );
            self::assertSame(
                ['min_final_resident_milli', $status, 3000, 6000],
                [
                    $rows[4]['key'],
                    $rows[4]['status'],
                    $rows[4]['actual_minimum_milli'],
                    $rows[4]['actual_maximum_milli'],
                ],
            );
        }
        $this->expectException(InvalidArgumentException::class);
        $evaluator->evaluate($overall, $institutional, $minimums + ['min_final_resident_milli' => 10000], $bounds);
    }
}
