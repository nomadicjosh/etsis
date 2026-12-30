<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\DegreeAudit\Repository\AcademicInputRepository;
use Domain\DegreeAudit\Repository\AcademicWorkRepository;
use Domain\DegreeAudit\Service\AcademicCalculationService;
use Domain\DegreeAudit\Service\AcademicInputService;
use Domain\DegreeAudit\Service\AcademicInputVerifier;
use Domain\DegreeAudit\Service\AcademicPolicyEvaluator;
use Domain\DegreeAudit\Service\AcademicWorkMatchService;
use Domain\DegreeAudit\Service\AcademicWorkService;
use Domain\DegreeAudit\Service\CourseMatchEvaluator;
use Domain\DegreeAudit\Service\GradingRepublicationVerifier;
use Domain\DegreeAudit\Service\RetainedAttemptReader;
use Domain\Gradebook\Service\RetainedGradingReader;
use Domain\Registration\Service\RetainedSectionReader;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Infrastructure\Persistence\Repository\SqlAcademicInputRepository;
use Infrastructure\Persistence\Repository\SqlAcademicWorkRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StudentRequirementsFixture;

final class AcademicReadRecoveryTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/StudentRequirementsFixture.php';
        require_once dirname(__DIR__) . '/Support/DegreeProgressFixture.php';
    }

    private function fixture(): StudentRequirementsFixture
    {
        $f = new StudentRequirementsFixture();
        $f->assign();
        $s = $f->f->sis;
        $s->service->register($f->student, $s->section()->id);
        return $f;
    }

    private function readers(
        StudentRequirementsFixture $f,
        ?AcademicWorkRepository $work = null,
        ?AcademicInputRepository $inventory = null,
    ): array {
        $s = $f->f->sis;
        $students = new SqlStudentRecordRepository($s->sql);
        $page = new AcademicWorkService(
            $work ?? new SqlAcademicWorkRepository($s->sql),
            $s->admissions,
            $students,
            $s->academicCredits(),
            $s->transferCredits(),
            $s->access,
            $s->transactions,
            $s->workPursuits(),
            $s->importedCredits()
        );
        $inputs = new AcademicInputService(
            new AcademicInputVerifier(
                $inventory ?? new SqlAcademicInputRepository($s->sql),
                $s->academicCredits(),
                $s->transferCredits(),
                $s->enrollmentLedger(),
                $s->importedCredits()
            ),
            $students,
            $f->service,
            $s->transactions,
            $s->workPursuits()
        );
        $grading = new GradingRepublicationVerifier(new RetainedGradingReader($f->f->history));
        return [
            'work' => $page,
            'matches' => new AcademicWorkMatchService($page, \DegreeProgressFixture::adjustments(
                $s,
                $f->f->history,
                $f->service,
                $f->f->catalog->fixture->cipher
            ), new CourseMatchEvaluator(), $f->service, $s->transactions, $grading),
            'verify' => $inputs,
            'calc' => new AcademicCalculationService(
                $inputs,
                $f->service,
                new AcademicPolicyEvaluator(),
                new RetainedAttemptReader(new RetainedSectionReader($f->f->history)),
                $students,
                $s->transactions,
                $grading
            ),
        ];
    }

    public static function readersAndChanges(): array
    {
        $items = [];
        foreach (['work', 'matches', 'verify', 'calc'] as $kind) {
            foreach (['read', 'actor'] as $change) {
                $items[] = [$kind, $change];
            }
        }
        return $items;
    }

    #[DataProvider('readersAndChanges')]
    public function testReadAuthorityAndActorChangesDuringCollectionReturnNoPrivateResult(
        string $kind,
        string $change,
    ): void {
        $f = $this->fixture();
        $s = $f->f->sis;
        $s->access->actor = $s->user();
        $other = $s->user();
        $mutate = static function () use ($s, $other, $change): void {
            if ($change === 'actor') {
                $s->access->actor = $other;
            } else {
                $s->access->staff = false;
                $s->access->grants = [];
            }
        };
        $page = $this->createStub(AcademicWorkRepository::class);
        $page->method('page')->willReturnCallback(static function ($student, $after) use ($s, $mutate): array {
            $rows = new SqlAcademicWorkRepository($s->sql)->page($student, $after);
            $mutate();
            return $rows;
        });
        $inventory = $this->createStub(AcademicInputRepository::class);
        $inventory->method('inventory')->willReturnCallback(static function ($student) use ($s, $mutate) {
            $result = new SqlAcademicInputRepository($s->sql)->inventory($student);
            $mutate();
            return $result;
        });
        $reader = $this->readers($f, $page, $inventory)[$kind];
        $before = $this->snapshot($f);
        try {
            match ($kind) {
                'work', 'matches' => $reader->page($f->student, $f->assignment),
                'verify' => $reader->collect($f->student, $f->assignment),
                'calc' => $reader->preview($f->student, $f->assignment),
            };
            self::fail('Changed reader accepted.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testBoundWorkMatchesVerificationAndCalculationReadWithoutNewFacts(): void
    {
        $f = $this->fixture();
        $readers = $this->readers($f);
        $before = $this->snapshot($f);
        $work = $readers['work']->page($f->student, $f->assignment);
        $matches = $readers['matches']->page($f->student, $f->assignment);
        self::assertSame($work['student_id'], $matches['student_id']);
        self::assertSame($work['assignment_id'], $matches['assignment_id']);
        self::assertSame(array_column($work['items'], 'id'), array_column($matches['items'], 'id'));
        self::assertSame($f->version->value, $matches['matches_context']['requirements_version_id']);
        self::assertCount(1, $readers['verify']->collect($f->student, $f->assignment)->items);
        self::assertSame('review', $readers['calc']->preview($f->student, $f->assignment)['status']);
        self::assertSame($before, $this->snapshot($f));
    }

    public function testMatchingHonorsTheInjectedSharedReadAllowance(): void
    {
        $f = $this->fixture();
        $reader = $this->readers($f)['matches'];
        $before = $this->snapshot($f);
        try {
            $reader->page($f->student, $f->assignment, budget: new HistoryReadBudget(maximumPages: 1));
            self::fail('Matching ignored the shared allowance.');
        } catch (HistoryReadLimitException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    private function snapshot(StudentRequirementsFixture $f): array
    {
        $result = [];
        foreach (
            ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_student_requirements',
            'sis_academic_credits', 'sis_enrollments', 'sis_audit'] as $table
        ) {
            $result[$table] = $f->f->digest($table);
        }
        return $result;
    }
}
