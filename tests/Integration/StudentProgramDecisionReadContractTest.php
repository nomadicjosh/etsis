<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use Domain\Student\StudentProgram;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class StudentProgramDecisionReadContractTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    private function pursuit(SisFixture $f): StudentProgram
    {
        $student = $f->student();
        $program = EntityId::generate();
        $f->sql->insert('sis_programs', [
            'id' => $program->value, 'code' => 'FIX.' . substr($program->value, -6),
            'title' => 'Fictional additional pursuit',
        ]);
        // An explicitly untracked earlier pursuit, for read-contract isolation only.
        $p = new StudentProgram(EntityId::generate(), $student->id, $program, $f->term);
        new SqlStudentRecordRepository($f->sql)->addAssignment($p);
        return $p;
    }

    private function statusReview(SisFixture $f, StudentProgram $p, bool $active): array
    {
        $page = $f->programStatusService()->history($p->studentId, $p->id);
        return $f->programStatusService()->review(
            $p->studentId,
            $p->id,
            $active,
            $page['current_assignment']['revision'],
            'Fictional protected status reason.'
        );
    }

    private function primary(SisFixture $f, StudentProgram $p): array
    {
        $page = $f->primaryProgramService()->history($p->studentId);
        return $f->primaryProgramService()->review(
            $p->studentId,
            $p->id,
            $page['record_revision'],
            'Fictional protected selection reason.'
        );
    }

    public function testStatusReadAndReviewAreBoundAndTheOriginalReceiptSurvivesReopening(): void
    {
        $f = new SisFixture();
        $p = $this->pursuit($f);
        $student = $f->admissions->student($p->studentId);
        $page = $f->programStatusService()->history($p->studentId, $p->id);
        self::assertSame($p->studentId->value, $page['student_id']);
        self::assertSame($student->personId->value, $page['person_id']);
        self::assertSame(0, $page['version']);
        self::assertSame('2026-08-10', $page['today']);
        self::assertSame($p->id->value, $page['current_assignment']['assignment_id']);
        self::assertSame($p->programId->value, $page['current_assignment']['program_id']);
        self::assertSame($p->entryTermId->value, $page['current_assignment']['entry_term_id']);
        self::assertFalse($page['current_assignment']['is_primary']);
        $preview = $this->statusReview($f, $p, false);
        self::assertSame([], $f->sql->rows('sis_history_events'));
        self::assertSame($page['student_id'], $preview['student_id']);
        self::assertSame($page['person_id'], $preview['person_id']);
        self::assertSame($p->id->value, $preview['assignment_id']);
        self::assertSame(0, $preview['version']);
        $receipt = $f->programStatusService()->commit($p->studentId, $p->id, $preview['review_token']);
        self::assertSame($preview['operation_id'], $receipt['operation_id']);
        self::assertSame($page['person_id'], $receipt['person_id']);
        self::assertSame($page['student_id'], $receipt['student_id']);
        $reopen = $this->statusReview($f, $p, true);
        $f->programStatusService()->commit($p->studentId, $p->id, $reopen['review_token']);
        $later = $f->sql->rows('sis_history_events');
        self::assertSame($receipt, $f->programStatusService()->commit($p->studentId, $p->id, $preview['review_token']));
        $fresh = $f->programStatusService()->history($p->studentId, $p->id);
        self::assertSame('active', $fresh['status']);
        self::assertSame(3, $fresh['version']);
        self::assertSame($later, $f->sql->rows('sis_history_events'));
    }

    public function testPrimaryReadAndReviewAreBoundAndReceiptSurvivesLaterSelectionAndClosure(): void
    {
        $f = new SisFixture();
        $p = $this->pursuit($f);
        $student = $f->admissions->student($p->studentId);
        $initial = $f->programStatusLedger()->primaryAssignment($student);
        $page = $f->primaryProgramService()->history($p->studentId);
        self::assertSame($p->studentId->value, $page['student_id']);
        self::assertSame($student->personId->value, $page['person_id']);
        self::assertSame(0, $page['version']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $page['record_revision']);
        $preview = $this->primary($f, $p);
        self::assertSame([], $f->sql->rows('sis_history_events'));
        self::assertSame($page['student_id'], $preview['student_id']);
        self::assertSame($page['person_id'], $preview['person_id']);
        self::assertSame($p->id->value, $preview['assignment_id']);
        self::assertSame(0, $preview['target_version']);
        $receipt = $f->primaryProgramService()->commit($p->studentId, $p->id, $preview['review_token']);
        self::assertSame($preview['operation_id'], $receipt['operation_id']);
        self::assertSame($page['person_id'], $receipt['person_id']);
        $selected = $f->programStatusService()->history($p->studentId, $p->id);
        self::assertTrue($selected['current_assignment']['is_primary']);
        $other = $this->primary($f, $initial);
        $f->primaryProgramService()->commit($p->studentId, $initial->id, $other['review_token']);
        $close = $this->statusReview($f, $p, false);
        $f->programStatusService()->commit($p->studentId, $p->id, $close['review_token']);
        $later = $f->sql->rows('sis_history_events');
        self::assertSame(
            $receipt,
            $f->primaryProgramService()->commit($p->studentId, $p->id, $preview['review_token'])
        );
        $fresh = $f->primaryProgramService()->history($p->studentId);
        self::assertSame($initial->id->value, $fresh['current_selection']['assignment_id']);
        self::assertSame('closed', $f->programStatusService()->history($p->studentId, $p->id)['status']);
        self::assertSame($later, $f->sql->rows('sis_history_events'));
    }

    public function testStatusContinuationHasFrozenRowsAndFreshAssignmentMetadata(): void
    {
        $f = new SisFixture();
        $p = $this->pursuit($f);
        for ($n = 0; $n < 12; $n++) {
            $plan = $this->statusReview($f, $p, $n % 2 !== 0);
            $f->programStatusService()->commit($p->studentId, $p->id, $plan['review_token']);
        }
        $page = $f->programStatusService()->history($p->studentId, $p->id);
        self::assertCount(10, $page['items']);
        self::assertNotNull($page['next_cursor']);
        $plan = $this->statusReview($f, $p, false);
        $f->programStatusService()->commit($p->studentId, $p->id, $plan['review_token']);
        $later = $f->sql->rows('sis_history_events');
        $next = $f->programStatusService()->history($p->studentId, $p->id, $page['next_cursor']);
        self::assertCount($page['version'] - 10, $next['items']);
        self::assertSame($page['version'] + 1, $next['version']);
        self::assertSame('closed', $next['current_assignment']['status']);
        self::assertSame($later, $f->sql->rows('sis_history_events'));
    }

    public function testPrimaryContinuationHasFrozenRowsAndFreshCurrentSelection(): void
    {
        $f = new SisFixture();
        $p = $this->pursuit($f);
        $initial = $f->programStatusLedger()->primaryAssignment($f->admissions->student($p->studentId));
        for ($n = 0; $n < 12; $n++) {
            $target = $n % 2 === 0 ? $p : $initial;
            $plan = $this->primary($f, $target);
            $f->primaryProgramService()->commit($p->studentId, $target->id, $plan['review_token']);
        }
        $page = $f->primaryProgramService()->history($p->studentId);
        self::assertCount(10, $page['items']);
        self::assertNotNull($page['next_cursor']);
        $plan = $this->primary($f, $p);
        $f->primaryProgramService()->commit($p->studentId, $p->id, $plan['review_token']);
        $later = $f->sql->rows('sis_history_events');
        $next = $f->primaryProgramService()->history($p->studentId, $page['next_cursor']);
        self::assertCount($page['version'] - 10, $next['items']);
        self::assertSame($page['version'] + 1, $next['version']);
        self::assertSame($p->id->value, $next['current_selection']['assignment_id']);
        self::assertSame($later, $f->sql->rows('sis_history_events'));
    }
}
