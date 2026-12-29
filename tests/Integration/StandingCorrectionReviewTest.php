<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Service\StandingCorrectionReviewService;
use PHPUnit\Framework\TestCase;
use Tests\Support\StandingProposalFixture;
use Tests\Support\StandingTermFixture;

/** Fictional students only: corrections to decided GPA standing open an office review, never an automatic change. */
final class StandingCorrectionReviewTest extends TestCase
{
    private function fixture(): StandingProposalFixture
    {
        require_once dirname(__DIR__) . '/Support/StandingProposalFixture.php';
        return new StandingProposalFixture();
    }

    private function service(\SisFixture $s): StandingCorrectionReviewService
    {
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        return new StandingCorrectionReviewService(
            new \Infrastructure\Persistence\Repository\SqlStandingCorrectionReviewRepository($s->sql),
            $s->standingLedger(),
            new \Infrastructure\Persistence\Repository\SqlStudentStandingRepository($s->sql),
            $s->academicInputs($s->requirementsReader()),
            new \Domain\DegreeAudit\Service\RetainedAttemptReader(
                new \Domain\Registration\Service\RetainedSectionReader($history)
            ),
            new \Domain\DegreeAudit\Service\AcademicPolicyEvaluator(),
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
            $s->standingService(),
            $s->dropCipher,
            $s->admissions,
        );
    }

    /** Accept a GPA proposal as a new period with the given dates, keeping earlier periods. */
    private function decide(
        StandingProposalFixture $f,
        string $starts = '2026-08-01',
        ?string $ends = null,
        ?EntityId $term = null,
    ): array {
        $service = $f->sis->standingService();
        $proposal = $service->propose($f->student, $f->pursuit, $term);
        $view = $service->view($f->student, $f->pursuit);
        $row = array_replace($f->row($proposal), ['starts_on' => $starts, 'ends_on' => $ends]);
        $review = $service->review(
            $f->student,
            $f->pursuit,
            [...$view['rows'], $row],
            $view['revision'],
            'Fictional reviewed GPA standing.',
            proposal: $proposal['proposal']
        );
        $service->commit(
            $f->student,
            $f->pursuit,
            new EntityId($review['operation_id']),
            $review['rows'],
            $review['revision'],
            $review['reason'],
            $review['review_token'],
            proposal: $review['proposal']
        );
        return $row;
    }

    private function correct(StandingProposalFixture $f, array $work, string $code): void
    {
        $s = $f->sis;
        $credit = $s->sql->one('sis_academic_credits', ['source_id' => $work['enrollment']->value]);
        $ledger = $s->academicCredits();
        $review = $ledger->review(
            $f->student,
            $work['section'],
            $work['enrollment'],
            new EntityId($work['grades'][$code]),
            (int) $credit['version'],
            reason: 'Fictional grade entered in error.',
        );
        $ledger->commit($f->student, $work['section'], $review['review_token']);
    }

    private function reviews(\SisFixture $s): array
    {
        return $s->sql->rows('sis_standing_correction_reviews');
    }

    private function standingFacts(\SisFixture $s): array
    {
        return [\EventStoreFixture::historyDigest($s->sql), $s->sql->rows('sis_student_standing'),
            $s->sql->rows('sis_standing_updates')];
    }

    public function testACorrectionThatChangesTheGpaOpensAReviewUnderTheRetainedPolicy(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $a = $f->work('A');
        $f->work('C');
        $period = $this->decide($f);
        self::assertSame('GOOD', $period['code']);
        // Today's policy would call any GPA from 0.5 good standing; the decision keeps its own published rules.
        $f->rules['bands'][1]['minimum_gpa_milli'] = 500;
        $f->publish();
        $this->correct($f, $a, 'F');
        $before = $this->standingFacts($s);
        $service = $this->service($s);
        $run = $service->run(50);
        self::assertSame(['students' => 1, 'opened' => 1, 'refreshed' => 0, 'closed' => 0, 'failed' => 0], $run);
        self::assertSame([], $s->sql->rows('sis_standing_rechecks'));
        self::assertSame($before, $this->standingFacts($s));
        [$row] = $this->reviews($s);
        self::assertSame('open', $row['status']);
        self::assertSame($period['id'], $row['period_id']);
        $page = $service->page('open', 0);
        self::assertCount(1, $page['items']);
        $view = $service->view(new EntityId($page['items'][0]['id']));
        self::assertSame('GOOD', $view['original']['code']);
        self::assertSame(3000, $view['original']['gpa_milli']);
        self::assertSame(1000, $view['corrected']['gpa_milli']);
        self::assertSame(['status' => 'proposed', 'code' => 'REVIEW', 'title' => 'Fictional academic review'], $view['outcome']);
        self::assertSame(1, $view['policy']['version']);
        self::assertSame('cumulative', $view['policy']['basis']);
        self::assertSame('GOOD', $view['period']['code']);
        self::assertTrue($view['can_resolve']);
        self::assertTrue($view['can_change']);
        self::assertNull($view['change_unavailable']);
        $codes = array_column($view['definitions'], 'code');
        sort($codes);
        self::assertSame(['GOOD', 'REVIEW'], $codes);
        self::assertSame($before, $this->standingFacts($s), 'Opening a review never changes standing or notifies.');
        self::assertSame(['students' => 0, 'opened' => 0, 'refreshed' => 0, 'closed' => 0, 'failed' => 0], $service->run(50));
    }

    public function testWorkTheDecisionDidNotCountOpensNothing(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $f->work('A');
        $f->work('C');
        $this->decide($f);
        $later = $f->work('A');
        $this->correct($f, $later, 'F');
        $run = $this->service($s)->run(50);
        self::assertSame(1, $run['students']);
        self::assertSame(0, $run['opened']);
        self::assertSame([], $this->reviews($s));
        self::assertSame([], $s->sql->rows('sis_standing_rechecks'));
    }

    public function testRepeatedCorrectionsRefreshOneOpenReview(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $a = $f->work('A');
        $f->work('C');
        $this->decide($f);
        $service = $this->service($s);
        $this->correct($f, $a, 'C');
        self::assertSame(1, $service->run(50)['opened']);
        [$first] = $this->reviews($s);
        self::assertSame('GOOD', $first['outcome_code']);
        $this->correct($f, $a, 'F');
        $run = $service->run(50);
        self::assertSame(0, $run['opened']);
        self::assertSame(1, $run['refreshed']);
        [$row] = $this->reviews($s);
        self::assertSame($first['id'], $row['id']);
        self::assertSame(2, (int) $row['version']);
        self::assertSame('REVIEW', $row['outcome_code']);
        self::assertSame(1000, $service->view(new EntityId($row['id']))['corrected']['gpa_milli']);
    }

    public function testKeepNeedsAReasonAndLeavesTheStandingDecisionUnchanged(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $a = $f->work('A');
        $f->work('C');
        $this->decide($f);
        $service = $this->service($s);
        $this->correct($f, $a, 'F');
        $service->run(50);
        [$row] = $this->reviews($s);
        $id = new EntityId($row['id']);
        $before = $this->standingFacts($s);
        try {
            $service->keep($id, 1, '   ', EntityId::generate());
            self::fail('A review was kept without a reason.');
        } catch (ValidationException) {
        }
        $operation = EntityId::generate();
        $kept = $service->keep($id, 1, 'Fictional: the instructor confirmed the original standing stands.', $operation);
        self::assertSame('kept', $kept['status']);
        self::assertSame(['code' => 'GOOD', 'title' => 'Fictional good standing'], $kept['resolved']);
        self::assertFalse($kept['can_resolve']);
        self::assertSame($before, $this->standingFacts($s));
        [$stored] = $this->reviews($s);
        self::assertStringNotContainsString('instructor confirmed', (string) $stored['reason_ciphertext']);
        self::assertSame('kept', $service->keep($id, 1, 'Fictional: the instructor confirmed the original standing stands.', $operation)['status']);
        try {
            $service->keep($id, 1, 'Fictional second decision.', EntityId::generate());
            self::fail('A resolved review was decided again.');
        } catch (ConcurrentModificationException) {
        }
        // No further change: nothing reopens. A later correction that changes the GPA again opens a new review.
        $this->correct($f, $a, 'F');
        self::assertSame(0, $service->run(50)['opened']);
        $this->correct($f, $a, 'C');
        self::assertSame(1, $service->run(50)['opened']);
        $open = array_values(array_filter($this->reviews($s), static fn(array $r): bool => $r['status'] === 'open'));
        self::assertCount(1, $open);
        $view = $service->view(new EntityId($open[0]['id']));
        self::assertSame(1000, $view['earlier_review']['gpa_milli']);
        self::assertSame(2000, $view['corrected']['gpa_milli']);
    }

    public function testChangeRecordsANewDecisionAndKeepsTheOriginalInHistory(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $a = $f->work('A');
        $f->work('C');
        $period = $this->decide($f);
        $service = $this->service($s);
        $this->correct($f, $a, 'F');
        $service->run(50);
        [$row] = $this->reviews($s);
        $id = new EntityId($row['id']);
        $view = $service->view($id);
        $review = array_find($view['definitions'], static fn(array $d): bool => $d['code'] === 'REVIEW');
        try {
            $service->change($id, 2, $view['standing_version'], new EntityId($review['id']), 'Fictional.', EntityId::generate());
            self::fail('A stale review version was accepted.');
        } catch (ConcurrentModificationException) {
        }
        try {
            $service->change($id, 1, $view['standing_version'] - 1, new EntityId($review['id']), 'Fictional.', EntityId::generate());
            self::fail('A stale standing version was accepted.');
        } catch (ConcurrentModificationException) {
        }
        self::assertSame('open', $this->reviews($s)[0]['status']);
        $operation = EntityId::generate();
        $changed = $service->change(
            $id,
            1,
            $view['standing_version'],
            new EntityId($review['id']),
            'Fictional: the corrected grade places this term in academic review.',
            $operation
        );
        self::assertSame('changed', $changed['status']);
        self::assertSame('REVIEW', $changed['period']['code']);
        $rows = $s->sql->rows('sis_student_standing');
        self::assertCount(1, $rows);
        self::assertSame($period['id'], $rows[0]['id']);
        self::assertSame('REVIEW', $rows[0]['code']);
        $history = $s->standingService()->timeline($f->student, $f->pursuit);
        self::assertCount(2, $history['items']);
        $events = [];
        $s->standingLedger()->replay($f->student, $f->pursuit, null, null, static function ($stored) use (&$events): void {
            $events[] = $stored;
        });
        self::assertCount(2, $events);
        $original = \Domain\Student\StudentStanding::proposalEvidence($events[0]->event);
        self::assertSame(3000, intdiv($original->data['quality_points_milli'] * 1000, $original->data['gpa_credits_milli']));
        self::assertSame('GOOD', $events[0]->event->payload()['rows'][0]['code']);
        self::assertNull(\Domain\Student\StudentStanding::proposalEvidence($events[1]->event));
        self::assertSame('Fictional: the corrected grade places this term in academic review.', $events[1]->context->reason);
        self::assertCount(1, $s->sql->rows('sis_standing_updates'), 'The student is told once the standing changes.');
        self::assertSame('changed', $service->change(
            $id,
            1,
            $view['standing_version'],
            new EntityId($review['id']),
            'Fictional: the corrected grade places this term in academic review.',
            $operation
        )['status']);
        self::assertCount(2, $s->standingService()->timeline($f->student, $f->pursuit)['items']);
    }

    public function testEveryLaterDecisionThatCountedTheCorrectedWorkIsReviewed(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $a = $f->work('A');
        $f->work('C');
        $this->decide($f, '2026-01-01', '2026-05-31');
        $f->work('A');
        $this->decide($f, '2026-08-01');
        $this->correct($f, $a, 'F');
        $service = $this->service($s);
        self::assertSame(2, $service->run(50)['opened']);
        $codes = array_column($this->reviews($s), 'outcome_code');
        sort($codes);
        // First decision: (0 + 2) / 2 = 1.0. Later decision: (0 + 2 + 4) / 3 = 2.0. Each keeps its own work.
        self::assertSame(['GOOD', 'REVIEW'], $codes);
    }

    public function testTermDecisionsOnlyFollowCorrectionsToTheirOwnTerm(): void
    {
        require_once dirname(__DIR__) . '/Support/StandingTermFixture.php';
        $t = new StandingTermFixture();
        $f = $t->base;
        $s = $f->sis;
        $this->decide($f, '2026-08-01', null, $t->other);
        $service = $this->service($s);
        $grades = array_column(
            $s->academicCredits()->choices($f->student, $t->first['section'], $t->first['enrollment'])['items'],
            'id',
            'code'
        );
        $this->correct($f, $t->first + ['grades' => $grades], 'A');
        self::assertSame(0, $service->run(50)['opened'], 'Another term’s correction does not affect a term decision.');
        $this->correct($f, $t->second + ['grades' => $grades], 'F');
        self::assertSame(1, $service->run(50)['opened']);
        [$row] = $this->reviews($s);
        self::assertSame('term', $row['gpa_basis']);
        self::assertSame('26/SP', $row['term_code']);
        self::assertSame('REVIEW', $row['outcome_code']);
    }

    /** A decided standing with one open review after a correction lowered the GPA. */
    private function openReview(): array
    {
        $f = $this->fixture();
        $a = $f->work('A');
        $f->work('C');
        $this->decide($f);
        $service = $this->service($f->sis);
        $this->correct($f, $a, 'F');
        $service->run(50);
        [$row] = $this->reviews($f->sis);
        return [$f, $service, new EntityId($row['id'])];
    }

    /** Give the student a later main program, so the reviewed pursuit is no longer primary. */
    private function newMainProgram(StandingProposalFixture $f): void
    {
        $s = $f->sis;
        $program = EntityId::generate();
        $s->sql->insert('sis_programs', ['id' => $program->value, 'code' => 'FICTMAIN',
            'title' => 'Fictional later main program']);
        $later = $s->assignProgram($f->student, $program, $s->term);
        $r = $s->admissions->student($f->student);
        $revision = hash('sha256', json_encode([$r->id->value, $r->personId->value, $r->programId->value,
            $r->entryTermId->value, $r->active], JSON_THROW_ON_ERROR));
        $primary = $s->primaryProgramService();
        $primary->commit(
            $f->student,
            $later,
            $primary->review($f->student, $later, $revision, 'Fictional new main program.')['review_token']
        );
    }

    public function testChangeIsNotOfferedForAProgramThatIsNoLongerTheMainOne(): void
    {
        [$f, $service, $id] = $this->openReview();
        $s = $f->sis;
        $this->newMainProgram($f);
        $view = $service->view($id);
        self::assertTrue($view['can_resolve'], 'The earlier standing can still be kept.');
        self::assertFalse($view['can_change']);
        self::assertSame('not_primary_program', $view['change_unavailable']);
        self::assertSame([], $view['definitions']);
        $good = $s->sql->one('sis_standing_definitions', ['code' => 'REVIEW']);
        try {
            $service->change($id, 1, $view['standing_version'], new EntityId($good['id']), 'Fictional.', EntityId::generate());
            self::fail('The server accepted a change the screen does not offer.');
        } catch (AccessDeniedException) {
        }
        self::assertSame('kept', $service->keep($id, 1, 'Fictional: kept for the earlier program.', EntityId::generate())['status']);
    }

    public function testAClosedProgramNeedsTheCorrectionDutyBeforeChangeIsOffered(): void
    {
        [$f, $service, $id] = $this->openReview();
        $s = $f->sis;
        $this->newMainProgram($f);
        $r = $s->sql->one('sis_student_programs', ['id' => $f->pursuit->value]);
        $revision = hash('sha256', json_encode([$r['id'], $r['student_id'], $r['program_id'],
            $r['entry_term_id'], $r['status']], JSON_THROW_ON_ERROR));
        $status = $s->programStatusService();
        $status->commit(
            $f->student,
            $f->pursuit,
            $status->review($f->student, $f->pursuit, false, $revision, 'Fictional completed program.')['review_token']
        );
        $s->access->staff = false;
        $s->access->grants = ['sis:standing:manage', 'sis:student:read'];
        $view = $service->view($id);
        self::assertFalse($view['can_resolve']);
        self::assertFalse($view['can_change']);
        self::assertSame('closed_program_needs_correct_permission', $view['change_unavailable']);
        self::assertSame([], $view['definitions']);
        $s->access->grants[] = 'sis:standing:correct';
        $view = $service->view($id);
        self::assertTrue($view['can_resolve']);
        self::assertTrue($view['can_change']);
        self::assertNull($view['change_unavailable']);
        $review = array_find($view['definitions'], static fn(array $d): bool => $d['code'] === 'REVIEW');
        $changed = $service->change(
            $id,
            1,
            $view['standing_version'],
            new EntityId($review['id']),
            'Fictional historical correction after the grade error.',
            EntityId::generate()
        );
        self::assertSame('changed', $changed['status']);
        self::assertSame('REVIEW', $changed['period']['code']);
    }

    public function testReviewsNeedStandingDutiesAndStudentRead(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $a = $f->work('A');
        $f->work('C');
        $this->decide($f);
        $this->correct($f, $a, 'F');
        $service = $this->service($s);
        $service->run(50);
        [$row] = $this->reviews($s);
        $s->access->staff = false;
        foreach ([[], ['sis:standing:manage'], ['sis:student:read']] as $grants) {
            $s->access->grants = $grants;
            foreach (
                [
                static fn() => $service->page('open', 0),
                static fn() => $service->view(new EntityId($row['id'])),
                static fn() => $service->keep(new EntityId($row['id']), 1, 'Fictional.', EntityId::generate()),
                ] as $call
            ) {
                try {
                    $call();
                    self::fail('A standing review was available without both duties.');
                } catch (AccessDeniedException) {
                }
            }
        }
        $s->access->grants = ['sis:standing:manage', 'sis:student:read'];
        self::assertCount(1, $service->page('open', 0)['items']);
        self::assertSame('open', $this->reviews($s)[0]['status']);
    }
}
