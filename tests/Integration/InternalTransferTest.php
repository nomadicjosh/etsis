<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Registration\ValueObject\EnrollmentHistoryId;
use Domain\Audit\Repository\AuditTrail;
use Domain\Registration\ValueObject\RegistrationBatchSelection;
use Domain\Registration\RegistrationWindow;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\ValueObject\DateRange;
use PHPUnit\Framework\TestCase;
use Tests\Support\GraduationFixture;

final class InternalTransferTest extends TestCase
{
    private ?\Tests\Support\WorkflowRecoveryFixture $native = null;

    protected function tearDown(): void
    {
        $this->native?->close();
    }

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/GraduationFixture.php";
    }
    private function fixture(bool $confer = true): array
    {
        $g = new GraduationFixture(sis: $this->native?->sis);
        $s = $g->sis;
        if ($confer) {
            $g->confirm($g->review());
            $g->confirm($g->review("confer"));
        }
        $student = $g->curriculum->student;
        $target = EntityId::generate();
        $program = EntityId::generate();
        $s->sql->insert("sis_programs", [
            "id" => $program->value,
            "code" => "NEXT.UG",
            "title" => "Fictional receiving degree",
        ]);
        new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository(
            $s->sql,
        )->addAssignment(
            new \Domain\Student\StudentProgram(
                $target,
                $student,
                $program,
                $s->term,
            ),
        );
        $source = $s->sql->rows(
            "sis_academic_credits",
            ["student_id" => $student->value],
            1,
        )[0];
        $course = new EntityId($source["course_id"]);
        $version = $s->publishCourse($course);
        return [
            $g,
            $student,
            $target,
            [
                "source_credit_id" => $source["id"],
                "course_id" => $course->value,
                "course_version_id" => $version->value,
                "term_id" => $s->term->value,
                "credits_milli" => 3000,
                "grade_code" => "A",
            ],
        ];
    }
    private function confirm(
        GraduationFixture $g,
        EntityId $student,
        EntityId $target,
        array $r,
    ): array {
        return $g->sis
            ->internalTransfers()
            ->confirm(
                $student,
                $target,
                new EntityId($r["operation_id"]),
                $r["action"],
                $r["request"],
                $r["reason"],
                $r["revision"],
                $r["review_token"],
            );
    }
    private function grant(
        GraduationFixture $g,
        EntityId $student,
        EntityId $target,
        array $request,
    ): array {
        return $this->confirm(
            $g,
            $student,
            $target,
            $g->sis
                ->internalTransfers()
                ->review(
                    $student,
                    $target,
                    "grant",
                    $request,
                    "Fictional receiving evaluation approved.",
                ),
        );
    }
    public function testReceivingDecisionRetainsSourceAndCreatesTransferWorkOnlyInTheNewPursuit(): void
    {
        [$g, $student, $target, $r] = $this->fixture();
        $s = $g->sis;
        $service = $s->internalTransfers();
        $original = $s->sql->one("sis_academic_credits", [
            "id" => $r["source_credit_id"],
        ]);
        $credential = $g->current()["credential"];
        self::assertCount(1, $service->candidates($student, $target)["items"]);
        $result = $this->grant($g, $student, $target, $r);
        $award = new EntityId($result["award_id"]);
        $show = $service->view($student, $target, $award);
        self::assertSame($student->value, $show["student_id"]);
        self::assertSame($target->value, $show["receiving_assignment_id"]);
        $history = $service->timeline($student, $target, $award);
        self::assertSame($award->value, $history["award_id"]);
        self::assertSame($student->value, $history["student_id"]);
        self::assertSame($target->value, $history["receiving_assignment_id"]);
        self::assertNull($history["cursor"]);
        $earlier = $service->page($student, $target, $award);
        self::assertSame($award->value, $earlier["after"]);
        self::assertSame([], $earlier["items"]);
        $source = new EntityId($r["source_credit_id"]);
        self::assertSame($source->value, $service->candidates($student, $target, $source)["after"]);
        self::assertSame("transfer", $show["credit"]["credit_type"]);
        self::assertSame("2026-08-01", $show["completed_on"]);
        self::assertSame(
            $credential["id"],
            $show["source"]["source_credential_id"],
        );
        self::assertSame(
            $original,
            $s->sql->one("sis_academic_credits", [
                "id" => $r["source_credit_id"],
            ]),
        );
        self::assertSame($credential, $g->current()["credential"]);
        self::assertSame([], $s->sql->rows("sis_transfer_awards"));
        $inputs = $s
            ->inputVerifier()
            ->verify($student, new HistoryReadBudget());
        $received = $s
            ->workPursuits()
            ->forPursuit($inputs, $student, $target, new HistoryReadBudget());
        self::assertCount(1, $received->items);
        self::assertSame(
            "same_institution",
            $received->items[0]["transfer_source"],
        );
        self::assertSame($show["credit"]["id"], $received->items[0]["id"]);
        self::assertCount(0, $service->candidates($student, $target)["items"]);
        $this->expectException(ValidationException::class);
        $this->grant($g, $student, $target, $r);
    }
    public function testReceivingHistoryReadRollsBackWhenTransferAuthorityIsRevoked(): void
    {
        [$g, $student, $target, $request] = $this->fixture();
        $s = $g->sis;
        $award = new EntityId($this->grant($g, $student, $target, $request)['award_id']);
        $s->access->staff = false;
        $s->access->grants = ['sis:student:read', 'sis:transfer:manage'];
        $before = $s->audit->forSubject($award);
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')
            ->with($s->access->actor, 'transfer.receiving_history_read', $award)
            ->willReturnCallback(static function (EntityId $actor, string $action, EntityId $subject) use ($s): void {
                $s->audit->record($actor, $action, $subject);
                $s->access->grants = ['sis:student:read'];
            });
        try {
            $s->internalTransfers($audit)->timeline($student, $target, $award);
            self::fail('The receiving history was returned after transfer authority was revoked.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $s->audit->forSubject($award));
        }
        $s->access->grants[] = 'sis:transfer:manage';
        $history = $s->internalTransfers()->timeline($student, $target, $award);
        self::assertSame(['grant'], array_column($history['items'], 'action'));
        self::assertCount(count($before) + 1, $s->audit->forSubject($award));
    }

    public function testAwardPageVerifiesTheNextAwardAndRejectsAForeignPursuitCursor(): void
    {
        if (getenv('ETSIS_WORKFLOW_NATIVE_QUALIFICATION') === '1') {
            require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
            $this->native = new \Tests\Support\WorkflowRecoveryFixture();
        }
        [$g, $student, $target, $original] = $this->fixture(false);
        $s = $g->sis;
        $window = $s->windowPolicies();
        $review = $window->review($s->term, new RegistrationWindow(new DateRange(
            $s->clock->now()->modify('-1 day'),
            $s->clock->now()->modify('+1 day'),
        ), 15), 0, 'Approve a fictional registration window for completed coursework.');
        $window->publish($s->term, $review['review_token']);
        $requests = [$original];
        for ($index = 0; $index < 10; $index++) {
            $section = $s->section(fee: 0);
            $version = $s->publishCourse($section->courseId);
            $enrollment = $s->service->register($student, $section->id, assignment: $g->curriculum->assignment)->id;
            $grades = $s->academicCredits();
            $available = $grades->choices($student, $section->id, $enrollment)['items'];
            $grade = new EntityId(array_column($available, 'id', 'code')['A']);
            $review = $grades->review($student, $section->id, $enrollment, $grade, 0);
            $grades->commit($student, $section->id, $review['review_token']);
            $dates = $s->academicDates();
            $review = $dates->review($student, $section->id, $enrollment, '2026-08-01', 1, 'Fictional completion.');
            $dates->commit($student, $section->id, $review['review_token']);
            $credit = $s->sql->one('sis_academic_credits', ['source_id' => $enrollment->value]);
            $requests[] = array_replace($original, [
                'source_credit_id' => $credit['id'], 'course_id' => $section->courseId->value,
                'course_version_id' => $version->value,
            ]);
        }
        $g->confirm($g->review());
        $g->confirm($g->review('confer'));
        foreach ($requests as $request) {
            $this->grant($g, $student, $target, $request);
        }
        $service = $s->internalTransfers();
        $first = $service->page($student, $target);
        self::assertCount(10, $first['items']);
        $cursor = new EntityId($first['next_after']);
        $next = $service->page($student, $target, $cursor);
        self::assertCount(1, $next['items']);
        self::assertNull($next['next_after']);
        try {
            $service->page($student, $g->curriculum->assignment, $cursor);
            self::fail('The list accepted an award cursor from another pursuit.');
        } catch (AccessDeniedException) {
            self::assertSame($cursor->value, $next['after']);
        }
        $s->sql->execute('DELETE FROM sis_work_pursuit_scopes WHERE id = ?', [$next['items'][0]['credit']['id']]);
        $this->expectException(CorruptHistoryException::class);
        $service->page($student, $target);
    }

    public function testAnOrdinaryClosedOrActivePursuitDoesNotEstablishGraduation(): void
    {
        [$g, $student, $target, $r] = $this->fixture(false);
        self::assertSame(
            [],
            $g->sis->internalTransfers()->candidates($student, $target)[
                "items"
            ],
        );
        $this->expectException(ValidationException::class);
        $this->grant($g, $student, $target, $r);
    }
    public function testOriginalRetrySurvivesLaterRevocationAndChangedReceivingValuesAreRejected(): void
    {
        [$g, $student, $target, $request] = $this->fixture();
        $service = $g->sis->internalTransfers();
        $r = $service->review(
            $student,
            $target,
            "grant",
            $request,
            "Fictional evaluation.",
        );
        $result = $this->confirm($g, $student, $target, $r);
        $g->confirm($g->review("revoke"));
        $g->sis->clock->time = $g->sis->clock->time->modify("+1 day");
        self::assertSame($result, $this->confirm($g, $student, $target, $r));
        $r["request"]["credits_milli"] = 2000;
        $this->expectException(ValidationException::class);
        $this->confirm($g, $student, $target, $r);
    }
    public function testConfirmedReadReturnsTheRecordedResultAndRecordsNothing(): void
    {
        [$g, $student, $target, $request] = $this->fixture();
        $service = $g->sis->internalTransfers();
        $r = $service->review($student, $target, "grant", $request, "Fictional evaluation.");
        $read = static fn (): array => $service->confirmed(
            $student,
            $target,
            new EntityId($r["operation_id"]),
            $r["action"],
            $r["request"],
            $r["reason"],
            $r["revision"],
            $r["review_token"],
        );
        try {
            $read();
            self::fail("An unconfirmed receiving decision was read back.");
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            self::assertTrue(true);
        }
        $result = $this->confirm($g, $student, $target, $r);
        $tables = ["sis_history_events", "sis_history_streams", "sis_history_operations", "sis_audit"];
        $snapshot = static fn (): array => array_map(static fn (string $t): array => $g->sis->sql->rows($t), $tables);
        $before = $snapshot();
        self::assertSame($result, $read());
        self::assertSame($before, $snapshot());
        $g->sis->access->actor = $g->sis->user();
        try {
            $read();
            self::fail("Another registrar read the receiving decision result.");
        } catch (ValidationException | AccessDeniedException) {
            self::assertSame($before, $snapshot());
        }
    }

    public function testOtherRegistrarsCannotReadAnOriginalReceivingDecisionByReference(): void
    {
        [$g, $student, $target, $request] = $this->fixture();
        $award = new EntityId($this->grant($g, $student, $target, $request)["award_id"]);
        $g->sis->access->actor = $g->sis->user();
        $service = $g->sis->internalTransfers();
        self::assertSame($award->value, $service->view($student, $target, $award)["id"]);
        $this->expectException(\Domain\Shared\Exception\RecordNotFoundException::class);
        $service->decision($student, $target, $award, $award);
    }

    public function testVoidAmendAndReinstatePreserveLineageAndDoNotPermitExcessCredit(): void
    {
        [$g, $student, $target, $request] = $this->fixture();
        $service = $g->sis->internalTransfers();
        $result = $this->grant($g, $student, $target, $request);
        $award = new EntityId($result["award_id"]);
        $source = $service->view($student, $target, $award)["source"];
        $amend = $service->review(
            $student,
            $target,
            "amend",
            [
                "award_id" => $award->value,
                "credits_milli" => 2000,
                "grade_code" => "A",
            ],
            "Fictional partial receiving credit.",
        );
        $this->confirm($g, $student, $target, $amend);
        $void = $service->review(
            $student,
            $target,
            "void",
            ["award_id" => $award->value],
            "Fictional withdrawal of evaluation.",
        );
        $this->confirm($g, $student, $target, $void);
        self::assertSame(
            "V",
            $service->view($student, $target, $award)["credit"]["status"],
        );
        self::assertSame(
            2000,
            $service->view($student, $target, $award)["retained_credits_milli"],
        );
        $restore = $service->review(
            $student,
            $target,
            "reinstate",
            [
                "award_id" => $award->value,
                "credits_milli" => 3000,
                "grade_code" => "A",
            ],
            "Fictional restored evaluation.",
        );
        $this->confirm($g, $student, $target, $restore);
        $before = \EventStoreFixture::historyDigest($g->sis->sql);
        foreach (["grant" => $result, "amend" => $amend, "void" => $void, "reinstate" => $restore] as $action => $item) {
            $operation = new EntityId($item["operation_id"]);
            $receipt = $service->decision($student, $target, $award, $operation);
            self::assertSame($action, $receipt["action"]);
            self::assertSame($operation->value, $receipt["operation_id"]);
            self::assertSame($award->value, $receipt["award_id"]);
            self::assertSame($action === "grant" ? 3000 : ($item["request"]["credits_milli"] ?? null), $receipt["credits_milli"]);
            self::assertSame($action === "void" ? null : "A", $receipt["grade_code"]);
            self::assertArrayNotHasKey("reason", $receipt);
        }
        self::assertSame($before, \EventStoreFixture::historyDigest($g->sis->sql));
        self::assertSame(
            $source,
            $service->view($student, $target, $award)["source"],
        );
        self::assertCount(
            4,
            $service->timeline($student, $target, $award)["items"],
        );
        $this->expectException(ValidationException::class);
        $service->review(
            $student,
            $target,
            "amend",
            [
                "award_id" => $award->value,
                "credits_milli" => 4000,
                "grade_code" => "A",
            ],
            "Cannot create unearned units.",
        );
    }
    public function testStaleSourceRevocationStopsConfirmationWithoutCreatingAnyReceivingCredit(): void
    {
        [$g, $student, $target, $request] = $this->fixture();
        $service = $g->sis->internalTransfers();
        $review = $service->review(
            $student,
            $target,
            "grant",
            $request,
            "Fictional pending evaluation.",
        );
        $g->confirm($g->review("revoke"));
        try {
            $this->confirm($g, $student, $target, $review);
            self::fail("Revoked original credential was accepted.");
        } catch (ValidationException) {
            self::assertSame(
                [],
                $g->sis->sql->rows("sis_internal_transfer_awards"),
            );
        }
    }
    private function sharedServices(\SisFixture $s): array
    {
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $credits = new \Infrastructure\Persistence\Repository\SqlTransferCreditRepository(
            $s->sql,
        );
        $awards = new \Infrastructure\Persistence\Repository\SqlTransferAwardRepository(
            $s->sql,
            $s->gradeCatalog(),
        );
        return [
            new \Domain\Transfer\Service\TransferCourseService(
                $s->transferCredits(),
                $credits,
                $awards,
                $s->registration,
                new \Domain\Catalog\Service\PublishedCourseReader($history),
                $history,
                $s->transactions,
                $s->access,
                $s->dropCipher,
                $s->clock,
                $s->audit,
                new \Infrastructure\Persistence\Repository\SqlCourseSearchRepository(
                    $s->sql,
                ),
            ),
            new \Domain\Transfer\Service\TransferAcademicDetailsService(
                $s->transferCredits(),
                $credits,
                $awards,
                $s->registration,
                $history,
                $s->transactions,
                $s->access,
                $s->dropCipher,
                $s->clock,
                $s->audit,
            ),
        ];
    }
    public function testReceivingCourseAndPostingCorrectionsKeepActualSourceDatesAndLineage(): void
    {
        [$g, $student, $target, $request] = $this->fixture();
        $s = $g->sis;
        $result = $this->grant($g, $student, $target, $request);
        $award = new EntityId($result["award_id"]);
        $original = $s->internalTransfers()->view($student, $target, $award);
        [$courses, $periods] = $this->sharedServices($s);
        $course = EntityId::generate();
        $s->registration->addCourse(
            new \Domain\Catalog\Course(
                $course,
                "REC.301",
                "Fictional received subject",
                3000,
            ),
        );
        $version = $s->publishCourse($course);
        $review = $courses->review(
            $student,
            $award,
            $version,
            0,
            "2026-08-10",
            "Fictional receiving course correction.",
            $course,
        );
        $courses->commit($student, $award, $review["review_token"]);
        $fresh = $s->internalTransfers()->view($student, $target, $award);
        self::assertSame("REC.301", $fresh["credit"]["course_code"]);
        $term = $s->sql->one("sis_terms", ["id" => $s->term->value]);
        $term["id"] = EntityId::generate()->value;
        $term["code"] = "REC.26";
        $s->sql->insert("sis_terms", $term);
        $r = $periods->review(
            $student,
            $award,
            null,
            $fresh["credit"]["version"],
            "Fictional receiving posting correction.",
            $fresh["completed_on"],
            "2026-08-10",
            new EntityId($term["id"]),
        );
        $periods->commit($student, $award, $r["review_token"]);
        $periods->commit($student, $award, $r["review_token"]);
        $fresh = $s->internalTransfers()->view($student, $target, $award);
        $receiving = $s->internalTransfers();
        $courseReceipt = $receiving->decision($student, $target, $award, new EntityId($review["operation_id"]));
        self::assertSame("course_history", $courseReceipt["action"]);
        self::assertSame("REC.301", $courseReceipt["course_code"]);
        self::assertSame($version->value, $courseReceipt["course_version_id"]);
        $termReceipt = $receiving->decision($student, $target, $award, new EntityId($r["operation_id"]));
        self::assertSame("posting_term_changed", $termReceipt["action"]);
        self::assertSame("REC.26", $termReceipt["term_code"]);
        $page = $receiving->timeline($student, $target, $award);
        self::assertSame(3, $page['through_version']);
        self::assertSame([1, 2, 3], array_column($page['items'], 'position'));
        [$grant, $courseChange, $termChange] = $page['items'];
        self::assertSame($grant['course_code'], $courseChange['previous_course_code']);
        self::assertSame($grant['course_title'], $courseChange['previous_course_title']);
        self::assertSame($courseReceipt['course_code'], $courseChange['course_code']);
        self::assertSame($grant['term_code'], $termChange['previous_term_code']);
        self::assertSame($termReceipt['term_code'], $termChange['term_code']);
        self::assertSame($term["id"], $fresh["credit"]["term_id"]);
        self::assertSame($original["source"], $fresh["source"]);
        self::assertSame($original["completed_on"], $fresh["completed_on"]);
        $this->expectException(ValidationException::class);
        $periods->review(
            $student,
            $award,
            null,
            $fresh["credit"]["version"],
            "Cannot invent a newer completion.",
            "2026-08-02",
            "2026-08-10",
        );
    }
    public function testOwnerAndIncompleteStaffDutiesCannotEvaluateAndForeignPursuitsCannotRead(): void
    {
        [$g, $student, $target, $request] = $this->fixture();
        $s = $g->sis;
        $service = $s->internalTransfers();
        $s->access->staff = false;
        try {
            $service->candidates($student, $target);
            self::fail("Owner acquired registrar authority.");
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertSame([], $s->sql->rows("sis_internal_transfer_awards"));
        }
        $s->access->grants = ["sis:transfer:manage"];
        try {
            $this->grant($g, $student, $target, $request);
            self::fail("Student read duty was bypassed.");
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertTrue(true);
        }
        $s->access->staff = true;
        $r = $this->grant($g, $student, $target, $request);
        $this->expectException(
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        $service->view(
            $student,
            $g->curriculum->assignment,
            new EntityId($r["award_id"]),
        );
    }
    public function testAProjectionFailureAfterJournalAndCreditWritesRollsBackTheWholeDecision(): void
    {
        [$g, $student, $target, $request] = $this->fixture();
        $s = $g->sis;
        $service = $s->internalTransfers();
        $review = $service->review(
            $student,
            $target,
            "grant",
            $request,
            "Fictional transactional evaluation.",
        );
        $names = [
            "sis_history_events",
            "sis_academic_credits",
            "sis_work_pursuit_scopes",
            "sis_internal_transfer_awards",
            "sis_audit",
        ];
        $before = [];
        foreach ($names as $name) {
            $before[$name] = $s->sql->rows($name);
        }
        $s->connection->pdo->exec(
            "CREATE TRIGGER internal_scope_failure BEFORE INSERT ON sis_work_pursuit_scopes BEGIN " .
                "SELECT RAISE(ABORT,'Fictional scope failure'); END",
        );
        $failed = false;
        try {
            $this->confirm($g, $student, $target, $review);
        } catch (\PDOException) {
            $failed = true;
        }
        self::assertTrue($failed);
        foreach ($before as $name => $rows) {
            self::assertSame($rows, $s->sql->rows($name));
        }
        $s->connection->pdo->exec("DROP TRIGGER internal_scope_failure");
        $this->confirm($g, $student, $target, $review);
        self::assertCount(1, $s->sql->rows("sis_internal_transfer_awards"));
    }
    public function testReceivedWorkCannotBeReattributedToAnotherPursuitOrOrdinarilyReused(): void
    {
        [$g, $student, $target, $request] = $this->fixture();
        $s = $g->sis;
        $r = $this->grant($g, $student, $target, $request);
        $record = $s
            ->internalTransfers()
            ->view($student, $target, new EntityId($r["award_id"]));
        $another = EntityId::generate();
        new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository(
            $s->sql,
        )->addAssignment(
            new \Domain\Student\StudentProgram(
                $another,
                $student,
                $s->program,
                $s->term,
            ),
        );
        $this->expectException(ValidationException::class);
        $s->workPursuits()->review(
            $student,
            new EntityId($record["credit"]["id"]),
            $another,
            "approve_reuse",
            "Cannot bypass a receiving decision.",
        );
    }

    public function testReceivingGradeAndResidencyDoNotCopyTheOriginalDegreeGpa(): void
    {
        [$g, $student, $target, $request] = $this->fixture();
        $s = $g->sis;
        $s->gradeScale([
            [
                "code" => "TR",
                "min_score_milli" => 0,
                "max_score_milli" => 100000,
                "points_milli" => 0,
                "passes" => true,
                "counts_gpa" => false,
            ],
        ]);
        $request["grade_code"] = "TR";
        $this->grant($g, $student, $target, $request);
        $input = $s
            ->workPursuits()
            ->forPursuit(
                $s->inputVerifier()->verify($student, new HistoryReadBudget()),
                $student,
                $target,
                new HistoryReadBudget(),
            );
        $attempts = array_map(
            [
                \Domain\DegreeAudit\ValueObject\PolicyAttempt::class,
                "fromAcademicWork",
            ],
            $input->items,
        );
        $policy = new \Domain\DegreeAudit\ValueObject\AuditCalculationPolicy(
            \Domain\DegreeAudit\ValueObject\RepeatCreditPolicy::HighestEarned,
            \Domain\DegreeAudit\ValueObject\RepeatGpaPolicy::AllEligible,
            \Domain\DegreeAudit\ValueObject\TransferGpaPolicy::IncludeEligible,
        );
        $totals = new \Domain\DegreeAudit\Service\AcademicPolicyEvaluator()->evaluate(
            $attempts,
            $policy,
        );
        self::assertSame(3000, $totals->earnedMilli);
        self::assertSame(0, $totals->residentMinimumMilli);
        self::assertSame(0, $totals->gpa->creditsMilli);
        self::assertNull($totals->gpa->milli());
        self::assertArrayNotHasKey("earned_ceus", $input->items[0]);
    }
    public function testFormalReceivingCreditSuppliesAPrerequisiteThatOrdinaryGraduatedWorkCannot(): void
    {
        [$g, $student, $target, $request] = $this->fixture();
        $s = $g->sis;
        $course = EntityId::generate();
        $s->registration->addCourse(
            new \Domain\Catalog\Course(
                $course,
                "ADV.401",
                "Fictional advanced work",
                3000,
            ),
        );
        $s->registration->addPrerequisite(
            $course,
            new EntityId($request["course_id"]),
        );
        $s->publishCourse($course);
        $section = new \Domain\Registration\Section(
            EntityId::generate(),
            $course,
            $s->term,
            $s->access->actor,
            "ADV.01",
            10,
            true,
            true,
            new \Domain\Finance\ValueObject\Money(10000, "USD"),
        );
        $s->registration->addSection($section);
        $blocked = false;
        try {
            $s->service->register($student, $section->id, true, $target);
        } catch (\DomainException | ValidationException) {
            $blocked = true;
        }
        self::assertTrue($blocked);
        $received = $this->grant($g, $student, $target, $request);
        $award = new EntityId($received["award_id"]);
        $service = $s->internalTransfers();
        $credit = $service->view($student, $target, $award)["credit"];
        $accepted = $s->service->register($student, $section->id, true, $target);
        self::assertSame("A", $accepted->status->value);
        $entries = $s->sql->rows("sis_account_entries");
        self::assertNotEmpty($entries);
        $readProof = static function () use ($s, $accepted): array {
            $events = iterator_to_array(\EventStoreFixture::framework($s->connection->queryBuilder())
                ->getAggregateHistoryFor(new EnrollmentHistoryId($accepted->id->value)));
            return $events[0]->metaParam("prerequisite_evidence");
        };
        $proof = $readProof();
        self::assertSame($target->value, $proof["assignment_id"]);
        self::assertSame([$credit["id"]], array_column($proof["support"], "credit_id"));
        self::assertSame([$award->value], array_column($proof["support"], "source_id"));
        self::assertSame(["transfer"], array_column($proof["support"], "origin"));

        $next = $s->section();
        $s->registration->addPrerequisite($next->courseId, new EntityId($request["course_id"]));
        $selection = new RegistrationBatchSelection($next->id, $student)
            ->withPursuitChoices([$student->value => $target->value]);
        $batches = $s->registrationBatches();
        $pending = $batches->review($selection);
        self::assertSame("met", $pending["students"][0]["prerequisites"]["status"]);
        $void = $service->review(
            $student,
            $target,
            "void",
            ["award_id" => $award->value],
            "Fictional reversal of receiving evaluation.",
        );
        $this->confirm($g, $student, $target, $void);
        $before = \EventStoreFixture::historyDigest($s->sql);
        self::assertSame($entries, $s->sql->rows("sis_account_entries"));
        self::assertSame($accepted->id->value, $s->service->register($student, $section->id, true, $target)->id->value);
        self::assertSame($proof, $readProof());
        try {
            $batches->commit(
                new EntityId($pending["operation_id"]),
                $selection,
                $pending["revision"],
                $pending["review_token"],
            );
            self::fail("A voided receiving award preserved a pending confirmation.");
        } catch (ConcurrentModificationException) {
            self::assertSame($before, \EventStoreFixture::historyDigest($s->sql));
        }
        try {
            $s->service->register($student, $next->id, true, $target);
            self::fail("A voided receiving award satisfied a new prerequisite.");
        } catch (\DomainException | ValidationException) {
            self::assertSame($before, \EventStoreFixture::historyDigest($s->sql));
            self::assertSame($entries, $s->sql->rows("sis_account_entries"));
        }
    }
    public function testReceivingProjectionsRebuildFromTheSameJournalWithoutNewAcademicOrFinancialEvents(): void
    {
        [$g, $student, $target, $request] = $this->fixture();
        $s = $g->sis;
        $result = $this->grant($g, $student, $target, $request);
        $award = new EntityId($result["award_id"]);
        $review = $s
            ->internalTransfers()
            ->review(
                $student,
                $target,
                "amend",
                [
                    "award_id" => $award->value,
                    "credits_milli" => 2000,
                    "grade_code" => "A",
                ],
                "Fictional retained partial award.",
            );
        $this->confirm($g, $student, $target, $review);
        [$root, $facts] = $s
            ->transferCredits()
            ->decisionRecord($student, $award, new HistoryReadBudget());
        $credit = new EntityId($facts["id"]);
        $scope = $s->workPursuitLedger()->load($credit);
        $publication = new \Domain\Catalog\Service\PublishedCourseReader(
            \EventStoreFixture::history($s->connection->queryBuilder()),
        )->version(
            new EntityId($facts["course_id"]),
            new EntityId($root->courseVersion()),
            new HistoryReadBudget(),
        );
        $events = $s->sql->rows("sis_history_events");
        $finance = $s->financialEvents();
        $s->transactions->run(function () use (
            $s,
            $award,
            $credit,
            $root,
            $scope,
            $publication,
        ): void {
            $s->sql->execute(
                "DELETE FROM sis_internal_transfer_awards WHERE id = ?",
                [$award->value],
            );
            $s->sql->execute(
                "DELETE FROM sis_transfer_credit_streams WHERE id = ?",
                [$award->value],
            );
            $s->sql->execute(
                "DELETE FROM sis_work_pursuit_scopes WHERE id = ?",
                [$credit->value],
            );
            $s->sql->execute(
                "DELETE FROM sis_credit_course_versions WHERE id = ?",
                [$credit->value],
            );
            $s->sql->execute("DELETE FROM sis_academic_credits WHERE id = ?", [
                $credit->value,
            ]);
            new \Infrastructure\Persistence\Repository\SqlTransferCreditRepository(
                $s->sql,
            )->create($root->source(), $root->credit(), $publication);
            new \Infrastructure\Persistence\Repository\SqlWorkPursuitRepository(
                $s->sql,
            )->save($scope, 0);
        });
        self::assertSame(
            2000,
            $s->internalTransfers()->view($student, $target, $award)["credit"][
                "completed_milli"
            ],
        );
        self::assertSame($events, $s->sql->rows("sis_history_events"));
        self::assertSame($finance, $s->financialEvents());
    }
}
