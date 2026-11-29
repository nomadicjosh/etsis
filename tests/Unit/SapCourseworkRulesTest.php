<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Aid\ValueObject\SapCourseworkRules;
use Domain\Gradebook\Service\GradingScaleService;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class SapCourseworkRulesTest extends TestCase
{
    private function policy(): array
    {
        require_once dirname(__DIR__) . '/Support/SapCourseworkFixture.php';
        return ['repeat_completed' => 'highest_earned', 'repeat_gpa' => 'highest_grade',
            'withdrawal_gpa' => 'exclude', 'grading' => ['source' => 'global', 'program_id' => null,
                'version_id' => EntityId::generate()->value, 'maximum_milli' => 4000, 'is_default' => false,
                'definition' => ['grades' => \Tests\Support\SapCourseworkFixture::grades()]]];
    }

    private function row(array $policy, string $code, ?string $course = null, string $status = 'N'): array
    {
        $g = array_column($policy['grading']['definition']['grades'], null, 'code')[$code];
        $version = new EntityId($policy['grading']['version_id']);
        return ['id' => EntityId::generate()->value, 'course_id' => $course ?? EntityId::generate()->value,
            'course_code' => 'FICT.101', 'course_title' => 'Fictional course', 'origin' => 'institutional',
            'status' => $status, 'period' => ['id' => EntityId::generate()->value, 'code' => 'FICT.FALL',
                'starts_on' => '2026-08-01', 'ends_on' => '2026-12-20'],
            'attempted_milli' => 3000, 'completed_milli' => $g['passes'] && $status !== 'W' ? 3000 : 0,
            'quality_points_milli' => 3 * $g['points_milli'], 'grade' => [
                'id' => PublishedGradeId::forVersion($version, $code)->value, 'code' => $code,
                'points_milli' => $g['points_milli'], 'passes' => $g['passes'], 'counts_gpa' => $g['counts_gpa'],
                'scale_id' => GradingScaleService::GLOBAL_ID, 'scale_version_id' => $version->value,
            ], 'disposition' => 'included'];
    }

    public function testEveryRepeatRemainsAttemptedWhileCompletionAndGpaFollowIndependentPolicies(): void
    {
        $p = $this->policy();
        $a = $this->row($p, 'A');
        $b = $this->row($p, 'F', $a['course_id']);
        $r = SapCourseworkRules::calculate([$a, $b], $p);
        self::assertSame(6000, $r['attempted_milli']);
        self::assertSame(3000, $r['completed_milli']);
        self::assertSame(4000, $r['gpa_milli']);
        $p['repeat_gpa'] = 'all_eligible';
        self::assertSame(2000, SapCourseworkRules::calculate([$a, $b], $p)['gpa_milli']);
        $b = $this->row($p, 'A', $a['course_id']);
        self::assertSame(3000, SapCourseworkRules::calculate([$a, $b], $p)['completed_milli']);
        $p['repeat_completed'] = 'all_eligible';
        self::assertSame(6000, SapCourseworkRules::calculate([$a, $b], $p)['completed_milli']);
    }

    public function testLatestGpaUsesPostingPeriodRatherThanRecordingOrderAndRefusesAnAmbiguousTie(): void
    {
        $p = $this->policy();
        $p['repeat_gpa'] = 'latest_eligible';
        $a = $this->row($p, 'A');
        $b = $this->row($p, 'F', $a['course_id']);
        $b['period'] = ['id' => EntityId::generate()->value, 'code' => 'FICT.SPRING',
            'starts_on' => '2027-01-01', 'ends_on' => '2027-05-20'];
        self::assertSame(0, SapCourseworkRules::calculate([$b, $a], $p)['gpa_milli']);
        $b['period'] = $a['period'];
        $this->expectException(\InvalidArgumentException::class);
        SapCourseworkRules::calculate([$a, $b], $p);
    }

    public function testWithdrawalsAreAttemptsWithoutEarnedCreditsAndDoNotAssumeAnUnrecordedGpaGrade(): void
    {
        $p = $this->policy();
        $w = $this->row($p, 'W', status: 'W');
        $w['grade'] = null;
        $r = SapCourseworkRules::calculate([$w], $p);
        self::assertSame(3000, $r['attempted_milli']);
        self::assertSame(0, $r['completed_milli']);
        self::assertNull($r['gpa_milli']);
        $p['withdrawal_gpa'] = 'published';
        $this->expectException(\InvalidArgumentException::class);
        SapCourseworkRules::calculate([$w], $p);
    }

    public function testFutureAuditCeuAndVoidedAwardsDoNotSupplyAcademicSapCredits(): void
    {
        $p = $this->policy();
        $rows = [];
        foreach (['future_period', 'audit', 'ceu', 'voided'] as $disposition) {
            $row = $this->row($p, 'A');
            $row['disposition'] = $disposition;
            if ($disposition !== 'future_period') {
                $row['attempted_milli'] = $row['completed_milli'] = $row['quality_points_milli'] = 0;
                $row['grade'] = null;
            }
            if ($disposition === 'voided') {
                $row['origin'] = 'transfer';
                $row['status'] = 'V';
            }
            $rows[] = $row;
        }
        $r = SapCourseworkRules::calculate($rows, $p);
        self::assertSame(0, $r['attempted_milli']);
        self::assertSame(0, $r['completed_milli']);
        self::assertNull($r['gpa_milli']);
    }

    public function testAcceptedTransfersAlwaysEnterPaceEvenWhenInstitutionalRepeatCreditIsLimited(): void
    {
        $p = $this->policy();
        $a = $this->row($p, 'A');
        $t = $this->row($p, 'TR', $a['course_id'], 'A');
        $t['origin'] = 'transfer';
        $r = SapCourseworkRules::calculate([$a, $t], $p);
        self::assertSame(6000, $r['attempted_milli']);
        self::assertSame(6000, $r['completed_milli']);
        self::assertSame(4000, $r['gpa_milli']);
    }
}
