<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\GraduationFixture;
use Tests\Support\WorkflowRecoveryFixture;
use SisFixture;
use TranscriptFixture;
use RuntimeException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use PHPUnit\Framework\TestCase;

final class GraduationTest extends TestCase
{
    private ?WorkflowRecoveryFixture $native = null;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/GraduationFixture.php";
    }

    protected function tearDown(): void
    {
        $this->native?->close();
    }

    public function testReviewedEligibilityAndIndependentConferralCloseOnlyTheAwardedPursuit(): void
    {
        $f = new GraduationFixture();
        $review = $f->review();
        self::assertTrue($review["summary"]["eligible"]);
        $f->confirm($review);
        self::assertNull($f->current()["credential"]);
        $conferral = $f->review("confer");
        $f->confirm($conferral);
        self::assertSame(
            "Bachelor of Science",
            $f->current()["credential"]["proposal"]["title"],
        );
        self::assertSame(
            "closed",
            $f->sis->sql->rows(
                "sis_student_programs",
                ["id" => $f->curriculum->assignment->value],
                1,
            )[0]["status"],
        );
        self::assertTrue(
            $f->sis->admissions->student($f->curriculum->student)->active,
        );
        $before = $f->sis->sql->rows("sis_history_events");
        $f->confirm($conferral);
        self::assertSame($before, $f->sis->sql->rows("sis_history_events"));
        self::assertCount(0, $f->service->queue()["items"]);
    }

    public function testEvaluationReferenceSelectsTheOriginalReviewAndRequiresItsActor(): void
    {
        $f = new GraduationFixture();
        $student = $f->curriculum->student;
        $pursuit = $f->curriculum->assignment;
        $review = $f->review();
        $reference = new EntityId($review['operation_id']);
        try {
            $f->service->evaluationReceipt($student, $pursuit, $reference);
            self::fail('An unconfirmed eligibility reference returned a saved evaluation.');
        } catch (RecordNotFoundException) {
            self::assertTrue(true);
        }
        $f->confirm($review);
        $f->confirm($f->review());
        $events = $f->sis->sql->rows('sis_history_events');
        $original = $f->service->evaluationReceipt($student, $pursuit, $reference);
        self::assertSame($reference->value, $original['evaluation_reference']);
        self::assertSame(1, $original['version']);
        $numbered = $f->service->evaluation($student, $pursuit, 1, 'staff');
        unset($original['evaluation_reference']);
        self::assertSame($numbered, $original);
        self::assertSame($events, $f->sis->sql->rows('sis_history_events'));
        $f->sis->access->actor = $f->sis->user();
        $this->expectException(RecordNotFoundException::class);
        $f->service->evaluationReceipt($student, $pursuit, $reference);
    }

    public function testCredentialDecisionReceiptsPreserveOriginalWordingAndRequireTheActor(): void
    {
        $f = new GraduationFixture();
        $student = $f->curriculum->student;
        $pursuit = $f->curriculum->assignment;
        $f->confirm($f->review());
        $award = $f->review('confer');
        $f->confirm($award);
        $correction = $f->review('correct', ['title' => 'Corrected fictional title', 'honors' => '']);
        $f->confirm($correction);
        $revocation = $f->review('revoke');
        $f->confirm($revocation);
        $events = $f->sis->sql->rows('sis_history_events');
        $read = fn (array $decision) => $f->service->credentialDecisionReceipt(
            $student,
            $pursuit,
            new EntityId($decision['operation_id']),
        );
        self::assertSame('Bachelor of Science', $read($award)['credential']['proposal']['title']);
        self::assertSame('Corrected fictional title', $read($correction)['credential']['proposal']['title']);
        self::assertNull($read($revocation)['credential']);
        self::assertSame('revoke', $read($revocation)['action']);
        self::assertSame($events, $f->sis->sql->rows('sis_history_events'));
        $f->sis->access->actor = $f->sis->user();
        $this->expectException(RecordNotFoundException::class);
        $read($award);
    }

    public function testIncompleteCurriculumAndUnconfirmedInstitutionRequirementsCannotConfer(): void
    {
        foreach ([false, true] as $complete) {
            $f = new GraduationFixture($complete);
            $review = $f->review("eligibility", [
                "proposal" => $f->proposal,
                "attested" => false,
                "history_acknowledged" => true,
            ]);
            self::assertFalse($review["summary"]["eligible"]);
            $f->confirm($review);
            $before = $f->facts();
            try {
                $f->review("confer");
                self::fail(
                    "An incomplete eligibility decision must not confer.",
                );
            } catch (\Domain\Shared\Exception\ValidationException) {
                self::assertSame($before, $f->facts());
            }
        }
    }

    public function testCorrectionsAndRevocationRetainOriginalsAndNeverSilentlyReopen(): void
    {
        $f = new GraduationFixture();
        $f->confirm($eligibility = $f->review());
        $f->confirm($award = $f->review("confer"));
        $original = $f->current()["credential"];
        $f->confirm(
            $correction = $f->review("correct", [
                "title" => "Bachelor of Science in Computing",
                "honors" => "With distinction",
            ]),
        );
        self::assertSame($original["id"], $f->current()["credential"]["id"]);
        self::assertSame(
            "With distinction",
            $f->current()["credential"]["proposal"]["honors"],
        );
        $f->confirm($revocation = $f->review("revoke"));
        self::assertNull($f->current()["credential"]);
        self::assertTrue($f->current()["ever_awarded"]);
        self::assertSame(
            "closed",
            $f->sis->sql->rows(
                "sis_student_programs",
                ["id" => $f->curriculum->assignment->value],
                1,
            )[0]["status"],
        );
        $history = $f->service->timeline(
            $f->curriculum->student,
            $f->curriculum->assignment,
            "staff",
        );
        self::assertSame(
            ["eligibility", "confer", "correct", "revoke"],
            array_column($history["items"], "action"),
        );
        self::assertSame($original, $history["items"][1]["credential"]);
        self::assertStringNotContainsString(
            "Fictional reviewed graduation evidence",
            json_encode($history),
        );
        $before = $f->facts();
        foreach ([$eligibility, $award, $correction, $revocation] as $review) {
            $f->confirm($review);
        }
        self::assertSame($before, $f->facts());
    }

    public function testCredentialHistoryRefusesChangedSourceDuringItsRequiredAudit(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $f->confirm($f->review('confer'));
        $f->confirm($f->review('revoke'));
        $pursuit = $f->curriculum->assignment;
        $student = $f->curriculum->student;
        $saved = $f->service->timeline($student, $pursuit, 'staff');
        self::assertSame(['eligibility', 'confer', 'revoke'], array_column($saved['items'], 'action'));
        $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
        $audit->expects(self::once())->method('record')
            ->with($f->sis->access->actor, 'graduation.history_read', $pursuit)
            ->willReturnCallback(static function () use ($f, $pursuit): void {
                $f->sis->sql->update(
                    'sis_graduation_cases',
                    ['source_hash' => str_repeat('0', 64)],
                    ['id' => $pursuit->value],
                );
            });
        try {
            $f->service($audit)->timeline($student, $pursuit, 'staff');
            self::fail('Credential history was returned from inconsistent evidence.');
        } catch (CorruptHistoryException) {
            self::assertSame($saved, $f->service->timeline($student, $pursuit, 'staff'));
        }
    }

    public function testRequiredAuditFailureRollsBackAllChanges(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $review = $f->review("confer");
        $audit = new class implements \Domain\Audit\Repository\AuditTrail {
            public function record(
                \Domain\Shared\ValueObject\EntityId $actor,
                string $action,
                \Domain\Shared\ValueObject\EntityId $subject,
            ): void {
                throw new RuntimeException("Fictional required audit failure.");
            }
            public function forSubject(
                \Domain\Shared\ValueObject\EntityId $subject,
            ): array {
                return [];
            }
        };
        $before = $f->facts();
        try {
            $f->confirm($review, $f->service($audit));
            self::fail("Required audit must succeed.");
        } catch (RuntimeException $error) {
            self::assertSame(
                "Fictional required audit failure.",
                $error->getMessage(),
            );
            self::assertSame($before, $f->facts());
        }
    }

    public function testNewerEligibilityInvalidatesUnacceptedReviewsButNotAcceptedReceipts(): void
    {
        $f = new GraduationFixture();
        $f->confirm($eligibility = $f->review());
        $award = $f->review("confer");
        $f->confirm($f->review());
        $before = $f->facts();
        try {
            $f->confirm($award);
            self::fail("The selected eligibility decision changed.");
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($before, $f->facts());
        }
        $f->confirm($eligibility);
        self::assertSame($before, $f->facts());
    }

    public function testOwnerReadsAndIndependentGraduationDuties(): void
    {
        $f = new GraduationFixture();
        $f->sis->access->staff = false;
        $f->sis->access->grants = ["sis:student:read", "sis:graduation:review"];
        self::assertTrue($f->current()["can_review"]);
        self::assertFalse($f->current()["can_confer"]);
        $f->confirm($f->review());
        try {
            $f->review("confer");
            self::fail("Eligibility duty must not confer.");
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertNull($f->current()["credential"]);
        }
        $owner = $f->sis->admissions->person(
            $f->sis->admissions->student($f->curriculum->student)->personId,
        )->ownerUserId;
        $f->sis->access->actor = $owner;
        $f->sis->access->grants = [];
        $read = $f->service->current(
            $f->curriculum->student,
            $f->curriculum->assignment,
            "owner",
        );
        self::assertFalse($read["can_review"]);
        self::assertFalse($read["can_confer"]);
        $f->sis->access->actor = $f->sis->user();
        $this->expectException(
            \Domain\Shared\Exception\AccessDeniedException::class,
        );
        $f->service->current(
            $f->curriculum->student,
            $f->curriculum->assignment,
            "owner",
        );
    }

    public function testMissingSupportProjectionCannotHideAnAward(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $f->confirm($f->review("confer"));
        $f->sis->sql->execute("DELETE FROM sis_graduation_cases WHERE id = ?", [
            $f->curriculum->assignment->value,
        ]);
        $this->expectException(
            \Domain\Shared\EventSourcing\CorruptHistoryException::class,
        );
        $f->sis
            ->graduationReader()
            ->credentials(
                $f->curriculum->student,
                new \Domain\Shared\EventSourcing\HistoryReadBudget(),
            );
    }

    public function testGroupConferralKeepsIndividualAwardsAndOriginalReceipts(): void
    {
        $f = new GraduationFixture();
        $other = $f->anotherCandidate();
        $f->confirm($f->review());
        $other->confirm($other->review());
        self::assertCount(2, $f->service->queue()["items"]);
        $review = $f->service->reviewGroup(
            [
                [
                    "student_id" => $f->curriculum->student->value,
                    "pursuit_id" => $f->curriculum->assignment->value,
                ],
                [
                    "student_id" => $other->curriculum->student->value,
                    "pursuit_id" => $other->curriculum->assignment->value,
                ],
            ],
            "Fictional authorized ceremony selection.",
        );
        $reference = new \Domain\Shared\ValueObject\EntityId($review['group_id']);
        try {
            $f->service->groupReceipt($reference);
            self::fail('A group review is not an accepted receipt.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            self::assertCount(2, $f->service->queue()['items']);
        }
        $accepted = $f->service->confirmGroup($review["reviews"]);
        self::assertSame($reference->value, $accepted['group_id']);
        self::assertCount(2, $accepted['items']);
        self::assertNotSame($f->current()["credential"]["id"], $other->current()["credential"]["id"]);
        $before = $f->facts();
        self::assertSame($accepted, $f->service->confirmGroup($review["reviews"]));
        self::assertSame($before, $f->facts());

        $receipt = $f->service->groupReceipt($reference);
        self::assertSame($reference->value, $receipt['group_id']);
        self::assertSame(
            array_column($accepted['items'], 'operation_id'),
            array_column($receipt['items'], 'operation_id'),
        );
        self::assertSame($f->proposal['title'], $receipt['items'][0]['credential']['proposal']['title']);
        self::assertSame(
            array_diff_key($before, ['sis_audit' => true]),
            array_diff_key($f->facts(), ['sis_audit' => true]),
        );

        foreach ([$reference->value, $receipt['items'][1]['operation_id']] as $damaged) {
            $beforeAudit = $f->facts();
            $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
            $audit->expects(self::once())->method('record')->willReturnCallback(
                static function () use ($f, $damaged): void {
                    $f->sis->sql->update(
                        'sis_history_operations',
                        ['sealed_receipt' => 'fictional invalid receipt'],
                        ['id' => $damaged],
                    );
                }
            );
            try {
                $f->service(audit: $audit)->groupReceipt($reference);
                self::fail('A group receipt cannot omit damaged group or member evidence.');
            } catch (CorruptHistoryException) {
                self::assertSame($beforeAudit, $f->facts());
                self::assertSame($receipt, $f->service->groupReceipt($reference));
            }
        }

        $f->confirm($f->review('revoke'));
        self::assertSame($receipt, $f->service->groupReceipt($reference));
        $originalActor = $f->sis->access->actor;
        $f->sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
        try {
            $f->service->groupReceipt($reference);
            self::fail('Another staff actor received the original group.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            self::assertNotSame($originalActor, $f->sis->access->actor);
        } finally {
            $f->sis->access->actor = $originalActor;
        }
        $f->sis->access->staff = false;
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $f->service->groupReceipt($reference);
    }

    public function testAnIndividualAwardCannotBeClaimedAsPartOfAnAcceptedGroup(): void
    {
        $f = new GraduationFixture();
        $other = $f->anotherCandidate();
        $f->confirm($f->review());
        $other->confirm($other->review());
        $review = $f->service->reviewGroup([
            ['student_id' => $other->curriculum->student->value, 'pursuit_id' => $other->curriculum->assignment->value],
            ['student_id' => $f->curriculum->student->value, 'pursuit_id' => $f->curriculum->assignment->value],
        ], 'Fictional authorized ceremony selection.');
        $f->confirm($review['reviews'][1]);
        $before = $f->facts();
        try {
            $f->service->confirmGroup($review['reviews']);
            self::fail('An independently accepted member was counted as a group conferral.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($before, $f->facts());
            self::assertNull($other->current()['credential']);
        }
        $this->expectException(\Domain\Shared\Exception\RecordNotFoundException::class);
        $f->service->groupReceipt(new \Domain\Shared\ValueObject\EntityId($review['group_id']));
    }

    public function testOneStaleCandidateRollsBackTheWholeGroup(): void
    {
        $f = new GraduationFixture();
        $other = $f->anotherCandidate();
        $f->confirm($f->review());
        $other->confirm($other->review());
        $reviews = [$f->review("confer"), $other->review("confer")];
        $other->confirm($other->review());
        $before = $f->facts();
        try {
            $f->service->confirmGroup($reviews);
            self::fail("One stale candidate must roll back the selection.");
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($before, $f->facts());
            self::assertNull($f->current()["credential"]);
            self::assertNull($other->current()["credential"]);
        }
    }

    public function testGraduatedWorkCannotReachAnotherPursuitThroughEarlierOrdinaryReuse(): void
    {
        $f = new GraduationFixture();
        $s = $f->sis;
        $student = $f->curriculum->student;
        $target = \Domain\Shared\ValueObject\EntityId::generate();
        $program = \Domain\Shared\ValueObject\EntityId::generate();
        $s->sql->insert("sis_programs", [
            "id" => $program->value,
            "code" => "NEW.GRAD",
            "title" => "Fictional further study",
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
        $credit = new \Domain\Shared\ValueObject\EntityId(
            $s->sql->rows(
                "sis_academic_credits",
                ["student_id" => $student->value],
                1,
            )[0]["id"],
        );
        $scopes = $s->workPursuits();
        $review = $scopes->review(
            $student,
            $credit,
            $target,
            "approve_reuse",
            "Fictional earlier reuse approval.",
        );
        $scopes->commit($student, $credit, $review["review_token"]);
        $inputs = $s
            ->inputVerifier()
            ->verify(
                $student,
                new \Domain\Shared\EventSourcing\HistoryReadBudget(),
            );
        self::assertCount(
            1,
            $scopes->forPursuit(
                $inputs,
                $student,
                $target,
                new \Domain\Shared\EventSourcing\HistoryReadBudget(),
            )->items,
        );
        $f->confirm($f->review());
        $f->confirm($f->review("confer"));
        self::assertCount(
            0,
            $scopes->forPursuit(
                $inputs,
                $student,
                $target,
                new \Domain\Shared\EventSourcing\HistoryReadBudget(),
            )->items,
        );
        self::assertTrue(
            $scopes->page($student, assignment: $target)["items"][0][
                "transfer_required"
            ],
        );
        self::assertSame(
            "active",
            $s->sql->rows(
                "sis_student_programs",
                ["id" => $target->value],
                1,
            )[0]["status"],
        );
        $record = $s->admissions->student($student);
        $revision = hash(
            "sha256",
            json_encode(
                [
                    $record->id->value,
                    $record->personId->value,
                    $record->programId->value,
                    $record->entryTermId->value,
                    $record->active,
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
        $select = $s
            ->primaryProgramService()
            ->review(
                $student,
                $target,
                $revision,
                "Fictional continuing pursuit.",
            );
        $s->primaryProgramService()->commit(
            $student,
            $target,
            $select["review_token"],
        );
        self::assertSame(
            $program->value,
            $s->admissions->student($student)->programId->value,
        );
        $revoke = $scopes->review(
            $student,
            $credit,
            $target,
            "revoke_reuse",
            "Remove ineffective earlier reuse.",
        );
        $scopes->commit($student, $credit, $revoke["review_token"]);
        $this->expectException(
            \Domain\Shared\Exception\ValidationException::class,
        );
        $scopes->review(
            $student,
            $credit,
            $target,
            "approve_reuse",
            "Ordinary reuse cannot replace transfer.",
        );
    }

    public function testFinalAuditSourceDriftRollsBackConferralAndTheMutation(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $review = $f->review("confer");
        $audit = new class ($f->sis) implements
            \Domain\Audit\Repository\AuditTrail
        {
            public function __construct(private SisFixture $sis)
            {
            }
            public function record(
                \Domain\Shared\ValueObject\EntityId $actor,
                string $action,
                \Domain\Shared\ValueObject\EntityId $subject,
            ): void {
                $id = $this->sis->sql->rows("sis_academic_credits")[0]["id"];
                $this->sis->sql->update(
                    "sis_academic_credits",
                    ["completed_milli" => 0],
                    ["id" => $id],
                );
            }
            public function forSubject(
                \Domain\Shared\ValueObject\EntityId $subject,
            ): array {
                return [];
            }
        };
        $before = $f->facts();
        try {
            $f->confirm($review, $f->service($audit));
            self::fail("The final academic source changed.");
        } catch (\Domain\Shared\Exception\ValidationException | \Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($before, $f->facts());
        }
    }

    public function testCompletionRejectsSourceChangesAfterTheCredentialWasSaved(): void
    {
        foreach (["header", "academic", "pursuit", "identity"] as $source) {
            $f = new GraduationFixture();
            $f->confirm($f->review());
            $review = $f->review("confer");
            $records = $f->afterSave(static function () use ($f, $source): void {
                if ($source === "header") {
                    $f->sis->sql->update("sis_graduation_cases", ["source_hash" => str_repeat("0", 64)], [
                        "id" => $f->curriculum->assignment->value,
                    ]);
                } elseif ($source === "academic") {
                    $credit = $f->sis->sql->rows("sis_academic_credits")[0];
                    $f->sis->sql->update("sis_academic_credits", ["completed_milli" => 0], ["id" => $credit["id"]]);
                } elseif ($source === "pursuit") {
                    $f->sis->sql->update("sis_student_programs", ["status" => "active"], [
                        "id" => $f->curriculum->assignment->value,
                    ]);
                } else {
                    $person = $f->sis->admissions->student($f->curriculum->student)->personId;
                    $f->sis->sql->update("sis_persons", ["family_name" => "Changed during completion"], [
                        "id" => $person->value,
                    ]);
                }
            });
            $before = $f->facts();
            try {
                $f->confirm($review, $f->service(records: $records));
                self::fail("Completion must reject changes to " . $source . ".");
            } catch (ConcurrentModificationException | ValidationException | CorruptHistoryException) {
                self::assertSame($before, $f->facts(), $source);
            }
        }
    }

    public function testLaterGroupWritesCannotInvalidateAnEarlierCandidate(): void
    {
        $first = new GraduationFixture();
        $second = $first->anotherCandidate();
        foreach ([$first, $second] as $f) {
            $f->confirm($f->review());
        }
        $reviews = $first->service->reviewGroup(array_map(static fn(GraduationFixture $f): array => [
            "student_id" => $f->curriculum->student->value,
            "pursuit_id" => $f->curriculum->assignment->value,
        ], [$first, $second]), "Fictional reviewed group.");
        $writes = 0;
        $records = $first->afterSave(static function () use ($first, &$writes): void {
            if (++$writes === 2) {
                $first->sis->sql->update("sis_graduation_cases", ["source_hash" => str_repeat("0", 64)], [
                    "id" => $first->curriculum->assignment->value,
                ]);
            }
        });
        $before = $first->facts();
        try {
            $first->service(records: $records)->confirmGroup($reviews["reviews"]);
            self::fail("Every candidate must remain verified through the final group write.");
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($before, $first->facts());
        }
    }

    public function testTenCompletedCandidatesFitOneBoundedAtomicConferral(): void
    {
        if (getenv('ETSIS_WORKFLOW_NATIVE_QUALIFICATION') === '1') {
            require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
            $this->native = new WorkflowRecoveryFixture();
        }
        $first = new GraduationFixture(sis: $this->native?->sis);
        $candidates = [$first];
        for ($index = 1; $index < 10; $index++) {
            $candidates[] = $first->anotherCandidate();
        }
        foreach ($candidates as $f) {
            $f->confirm($f->review());
        }
        $reviews = $first->service->reviewGroup(array_map(static fn(GraduationFixture $f): array => [
            "student_id" => $f->curriculum->student->value,
            "pursuit_id" => $f->curriculum->assignment->value,
        ], $candidates), "Fictional completed ten-candidate ceremony.");
        self::assertCount(10, $first->service->confirmGroup($reviews["reviews"])["items"]);
        self::assertSame([], $first->service->queue()["items"]);
        foreach ($candidates as $f) {
            self::assertNotNull($f->current()["credential"]);
        }
        $before = $first->facts();
        self::assertCount(10, $first->service->confirmGroup($reviews["reviews"])["items"]);
        self::assertSame($before, $first->facts());
        $receipt = $first->service->groupReceipt(new EntityId($reviews['group_id']));
        $operations = array_column($reviews['reviews'], 'operation_id');
        self::assertSame($operations, array_column($receipt['items'], 'operation_id'));
        self::assertCount(10, array_unique(array_column(array_column($receipt['items'], 'credential'), 'id')));
        $first->sis->sql->update(
            'sis_history_operations',
            ['sealed_receipt' => 'fictional invalid receipt'],
            ['id' => $operations[9]],
        );
        $damaged = $first->facts();
        try {
            $first->service->confirmGroup($reviews['reviews']);
            self::fail('A group retry returned an accepted result with a damaged member receipt.');
        } catch (CorruptHistoryException) {
            self::assertSame($damaged, $first->facts());
        }
    }

    public function testDuplicateAndOversizedGroupSelectionsCannotMutate(): void
    {
        $f = new GraduationFixture();
        $candidate = [
            "student_id" => $f->curriculum->student->value,
            "pursuit_id" => $f->curriculum->assignment->value,
        ];
        $before = $f->facts();
        foreach (
            [[], [$candidate, $candidate], array_fill(0, 11, $candidate)] as $selection
        ) {
            try {
                $f->service->reviewGroup($selection, "Fictional ceremony.");
                self::fail("Invalid selection must fail.");
            } catch (\Domain\Shared\Exception\ValidationException) {
                self::assertSame($before, $f->facts());
            }
        }
    }

    public function testFutureOrMissingCompletionEvidenceCannotCreateGraduationEligibility(): void
    {
        $f = new GraduationFixture();
        $f->proposal["awarded_on"] = "2099-01-01";
        $before = $f->facts();
        try {
            $f->review();
            self::fail("Future graduation must not be conferred early.");
        } catch (\Domain\Shared\Exception\ValidationException) {
            self::assertSame($before, $f->facts());
        }
        $f->proposal["awarded_on"] = "2026-07-31";
        $this->expectException(
            \Domain\Shared\Exception\ValidationException::class,
        );
        $f->review();
    }

    public function testTranscriptRetainsAwardsAndOriginalDocumentsAfterCorrectionAndRevocation(): void
    {
        require_once dirname(__DIR__) . "/Support/TranscriptFixture.php";
        $t = new TranscriptFixture();
        $f = new GraduationFixture(true, $t->sis);
        $f->confirm($f->review());
        $f->confirm($f->review("confer"));
        $s = $f->sis;
        $request = \Domain\Shared\ValueObject\EntityId::generate();
        $actor = $s->access->actor;
        $s->access->actor = $s->admissions->person(
            $s->admissions->student($f->curriculum->student)->personId,
        )->ownerUserId;
        $t->campus->service->requestTranscript(
            $request,
            $f->curriculum->student,
            "pickup",
            "",
        );
        $s->access->actor = $actor;
        $renderer = $this->createStub(
            \Domain\Transcript\Service\TranscriptDocumentRenderer::class,
        );
        $renderer
            ->method("html")
            ->willReturnCallback([
                new \Infrastructure\Documents\ProtectedTranscriptRenderer(),
                "html",
            ]);
        $renderer
            ->method("pdf")
            ->willReturn("%PDF-1.4 Fictional graduation transcript");
        $service = $t->service($renderer);
        $review = $service->review($request);
        $id = new \Domain\Shared\ValueObject\EntityId($review["operation_id"]);
        $service->prepare(
            $request,
            $id,
            $review["revision"],
            true,
            $review["review_token"],
        );
        $original = $service->html($request, $id);
        self::assertStringContainsString("Conferred credentials", $original);
        self::assertStringContainsString("Bachelor of Science", $original);
        $stale = $service->review($request);
        $f->confirm(
            $f->review("correct", [
                "title" => "Bachelor of Science",
                "honors" => "With distinction",
            ]),
        );
        try {
            $service->prepare(
                $request,
                new \Domain\Shared\ValueObject\EntityId($stale["operation_id"]),
                $stale["revision"],
                true,
                $stale["review_token"],
            );
            self::fail(
                "A credential correction requires a new transcript review.",
            );
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($original, $service->html($request, $id));
        }
        $review = $service->review($request);
        $new = new \Domain\Shared\ValueObject\EntityId($review["operation_id"]);
        $service->prepare(
            $request,
            $new,
            $review["revision"],
            true,
            $review["review_token"],
        );
        self::assertStringContainsString(
            "With distinction",
            $service->html($request, $new),
        );
        $f->confirm($f->review("revoke"));
        self::assertSame($original, $service->html($request, $id));
        self::assertStringContainsString(
            "With distinction",
            $service->html($request, $new),
        );
        self::assertCount(
            0,
            $s
                ->graduationReader()
                ->credentials(
                    $f->curriculum->student,
                    new \Domain\Shared\EventSourcing\HistoryReadBudget(),
                ),
        );
    }
    public function testOnlyRevocationPermitsASeparatelyReviewedReopeningAndFreshConferral(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $f->confirm($f->review("confer"));
        $s = $f->sis;
        $pursuit = new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository(
            $s->sql,
        )->assignment($f->curriculum->assignment);
        $revision = hash(
            "sha256",
            json_encode(
                [
                    $pursuit->id->value,
                    $pursuit->studentId->value,
                    $pursuit->programId->value,
                    $pursuit->entryTermId->value,
                    $pursuit->status,
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
        try {
            $s->programStatusService()->review(
                $pursuit->studentId,
                $pursuit->id,
                true,
                $revision,
                "Fictional reopening.",
            );
            self::fail("A currently awarded pursuit must not reopen.");
        } catch (\Domain\Shared\Exception\ValidationException) {
            self::assertNotNull($f->current()["credential"]);
        }
        $original = $f->current()["credential"]["id"];
        $f->confirm($f->review("revoke"));
        $review = $s
            ->programStatusService()
            ->review(
                $pursuit->studentId,
                $pursuit->id,
                true,
                $revision,
                "Fictional reopening after revocation.",
            );
        $s->programStatusService()->commit(
            $pursuit->studentId,
            $pursuit->id,
            $review["review_token"],
        );
        $f->confirm($f->review());
        $f->confirm($f->review("confer"));
        self::assertNotSame($original, $f->current()["credential"]["id"]);
    }

    public function testChangedCanonicalPersonCannotReuseAnEarlierCredentialStream(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $other = $f->sis->legacyPerson(
            $f->sis->user(),
            "Fictional",
            "Unrelated person",
        );
        $f->sis->sql->update(
            "sis_students",
            ["person_id" => $other->id->value],
            ["id" => $f->curriculum->student->value],
        );
        $this->expectException(
            \Domain\Shared\EventSourcing\CorruptHistoryException::class,
        );
        $f->current();
    }
}
