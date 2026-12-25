<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Tests\Support\GraduationFixture;
use Tests\Support\WorkflowRecoveryFixture;
use Domain\Graduation\ValueObject\GraduationSchema;
use Domain\Graduation\Service\GraduationService;
use Domain\Audit\Repository\AuditTrail;
use Domain\DegreeAudit\Service\DegreeProgressRecordService;
use Domain\DegreeAudit\Service\RecordedProgressReader;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Infrastructure\Persistence\Repository\SqlDegreeProgressRecordRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use Domain\Shared\Service\ReviewProof;

final class GraduationEvaluationTest extends TestCase
{
    private ?WorkflowRecoveryFixture $native = null;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/GraduationFixture.php';
    }

    protected function tearDown(): void
    {
        $this->native?->close();
    }

    public function testSavedProgressSupportsASeparateEligibilityDecisionOnlyForMatchingEvidence(): void
    {
        if (getenv('ETSIS_WORKFLOW_NATIVE_QUALIFICATION') === '1') {
            require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
            $this->native = new WorkflowRecoveryFixture();
        }
        $f = new GraduationFixture(sis: $this->native?->sis);
        $s = $f->sis;
        $curriculum = $f->curriculum;
        $records = new SqlDegreeProgressRecordRepository($s->sql);
        $history = $curriculum->r->history;
        $service = new DegreeProgressRecordService(
            $f->progress(),
            $records,
            new SqlStudentRecordRepository($s->sql),
            $curriculum->service,
            $s->admissions,
            $history,
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            new RecordedProgressReader($records, $history),
        );
        $progress = $service->review($curriculum->student, $curriculum->assignment, 'Fictional final progress review.');
        $reference = new EntityId($progress['operation_id']);
        $recordArgs = [
            $curriculum->student,
            $curriculum->assignment,
            $reference,
            $progress['revision'],
            $progress['reason'],
            $progress['review_token'],
        ];
        try {
            $service->recorded(...$recordArgs);
            self::fail('An unrecorded progress record was read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
        $recorded = $service->confirm(...$recordArgs);
        $facts = $f->facts();
        self::assertSame($recorded, $service->recorded(...$recordArgs));
        self::assertSame($facts, $f->facts());
        $request = ['proposal' => $f->proposal, 'attested' => true, 'history_acknowledged' => true,
            'progress_reference' => $reference->value];
        $eligibility = $f->review(request: $request);
        self::assertNotSame($reference->value, $eligibility['operation_id']);
        self::assertTrue($eligibility['summary']['eligible']);
        $decision = [
            $curriculum->student,
            $curriculum->assignment,
            new EntityId($eligibility['operation_id']),
            $eligibility['action'],
            $eligibility['request'],
            $eligibility['revision'],
            $eligibility['reason'],
            $eligibility['review_token'],
        ];
        try {
            $f->service->confirmed(...$decision);
            self::fail('An unrecorded graduation decision was read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
        $saved = $f->confirm($eligibility);
        $facts = $f->facts();
        self::assertSame($saved, $f->service->confirmed(...$decision));
        self::assertSame($facts, $f->facts());
        self::assertSame($reference->value, $this->read($f)['progress_reference']);
        self::assertTrue($f->service->verifyEvaluation($curriculum->student, $curriculum->assignment, 1)['verified']);

        $s->clock->time = $s->clock->time->modify('+1 day');
        $request['proposal']['awarded_on'] = $s->clock->now()->format('Y-m-d');
        try {
            $f->review(request: $request);
            self::fail('A saved progress review was reused for a different graduation date.');
        } catch (ValidationException) {
            self::assertTrue(
                $f->service->verifyEvaluation($curriculum->student, $curriculum->assignment, 1)['verified'],
            );
        }
        self::assertSame($saved, $f->confirm($eligibility));
        $other = $f->anotherCandidate();
        $other->confirm($other->review());
        $group = $f->service->reviewGroup([
            ['student_id' => $curriculum->student->value, 'pursuit_id' => $curriculum->assignment->value],
            ['student_id' => $other->curriculum->student->value, 'pursuit_id' => $other->curriculum->assignment->value],
        ], 'Fictional ceremony approval.');
        $writes = 0;
        $duringConferral = $f->afterSave(static function () use ($s, $reference, &$writes): void {
            if (++$writes === 2) {
                $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$reference->value]);
            }
        });
        $beforeGroup = $f->facts();
        try {
            $f->service(records: $duringConferral)->confirmGroup($group['reviews']);
            self::fail('The group conferred a credential after its linked progress receipt was lost.');
        } catch (CorruptHistoryException) {
            self::assertSame(2, $writes);
            self::assertSame($beforeGroup, $f->facts());
        }
        try {
            $f->service->confirmedGroup($group['reviews']);
            self::fail('An unrecorded ceremony group was read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
        $conferred = $f->service->confirmGroup($group['reviews']);
        self::assertCount(2, $conferred['items']);
        $facts = $f->facts();
        self::assertSame($conferred, $f->service->confirmedGroup($group['reviews']));
        self::assertSame($facts, $f->facts());

        $progressReceipt = $s->sql->one('sis_history_operations', ['id' => $reference->value]);
        self::assertNotNull($progressReceipt);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$reference->value]);
        $before = $f->facts();
        try {
            $f->service->verifyEvaluation($curriculum->student, $curriculum->assignment, 1);
            self::fail('Reproduction accepted the linked observation without its operation receipt.');
        } catch (CorruptHistoryException) {
            self::assertSame($before, $f->facts());
        } finally {
            $s->sql->insert('sis_history_operations', $progressReceipt);
        }
        self::assertSame($reference->value, $this->read($f)['progress_reference']);
        self::assertTrue($f->service->verifyEvaluation($curriculum->student, $curriculum->assignment, 1)['verified']);
    }

    public function testOriginalEvaluationRemainsAvailableAfterConferralAndNeverRecalculatesOrChangesFacts(): void
    {
        $f = new GraduationFixture();
        $review = $f->review();
        $f->confirm($review);
        $f->confirm($f->review('confer'));
        $f->confirm($f->review('correct', [
            'title' => 'Corrected fictional credential', 'honors' => 'With distinction',
        ]));
        $f->confirm($f->review('revoke'));
        $before = $f->facts();
        $result = $f->service->evaluation($f->curriculum->student, $f->curriculum->assignment, 1, 'staff');
        self::assertSame(
            GraduationSchema::hash($review['summary']['progress']),
            GraduationSchema::hash($result['summary']),
        );
        // The evaluation keeps the readable audit frozen when eligibility was recorded.
        self::assertSame('recorded', $result['summary']['explanations']['status']);
        self::assertNotEmpty($result['summary']['explanations']['components']);
        self::assertTrue($result['eligible']);
        self::assertSame(GraduationSchema::hash($f->proposal), GraduationSchema::hash($result['proposal']));
        self::assertSame(1, $result['version']);
        self::assertTrue($result['institutional_review']['attested']);
        $after = $f->facts();
        self::assertCount(count($before['sis_audit']) + 1, $after['sis_audit']);
        unset($before['sis_audit'], $after['sis_audit']);
        self::assertSame($before, $after);
    }

    public function testChangedAndRevokedAwardsKeepTheExactConferralEvaluationAcrossHistoryPages(): void
    {
        $f = new GraduationFixture();
        $student = $f->curriculum->student;
        $pursuit = $f->curriculum->assignment;
        $f->confirm($f->review());
        $f->confirm($f->review());
        $f->confirm($f->review('confer'));
        for ($i = 1; $i <= 8; $i++) {
            $f->confirm($f->review('correct', ['title' => 'Fictional title ' . $i, 'honors' => '']));
        }
        $f->confirm($f->review('revoke'));
        $first = $f->service->timeline($student, $pursuit, 'staff');
        $last = $f->service->timeline($student, $pursuit, 'staff', $first['next_cursor']);
        self::assertSame(['correct', 'revoke'], array_column($last['items'], 'action'));
        self::assertSame([2, 2], array_column($last['items'], 'evaluation_version'));
        $f->sis->access->staff = false;
        $f->sis->access->grants = ['sis:student:read'];
        $limited = $f->service->timeline($student, $pursuit, 'staff', $first['next_cursor']);
        self::assertSame([null, null], array_column($limited['items'], 'evaluation_version'));
    }

    public function testLosingEvaluationAccessDuringTheHistoryAuditWithholdsLinks(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function () use ($f): void {
            $f->sis->access->staff = false;
            $f->sis->access->grants = ['sis:student:read'];
        });
        $this->expectException(AccessDeniedException::class);
        $f->service($audit)->timeline($f->curriculum->student, $f->curriculum->assignment, 'staff');
    }

    public function testEachDecisionRetainsItsOwnOutcomeAndClearanceConfirmations(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review('eligibility', ['proposal' => $f->proposal,
            'attested' => false, 'history_acknowledged' => false]));
        $f->confirm($f->review());
        $first = $this->read($f, 1);
        $second = $this->read($f, 2);
        self::assertFalse($first['eligible']);
        self::assertSame(['attested' => false, 'history_acknowledged' => false], $first['institutional_review']);
        self::assertTrue($second['eligible']);
        self::assertSame(GraduationSchema::hash($first['summary']), GraduationSchema::hash($second['summary']));
        self::assertSame([1, 2], array_column($f->service->timeline(
            $f->curriculum->student,
            $f->curriculum->assignment,
            'staff'
        )['items'], 'evaluation_version'));
        $this->expectException(HistoryReadLimitException::class);
        $f->sis->graduationReader()->load(
            $f->curriculum->student,
            $f->curriculum->assignment,
            new HistoryReadBudget(maximumEvents: 1),
            1
        );
    }

    public function testLaterAcademicCorrectionsDoNotRewriteAnOriginalEvaluation(): void
    {
        $f = new GraduationFixture();
        $review = $f->review();
        $f->confirm($review);
        $row = $f->sis->sql->rows('sis_academic_credits')[0];
        $section = new EntityId($f->sis->sql->one('sis_enrollments', ['id' => $row['source_id']])['section_id']);
        $date = $f->sis->academicDates()->review(
            $f->curriculum->student,
            $section,
            new EntityId($row['source_id']),
            null,
            2,
            'Fictional correction to an unknown completion date.'
        );
        $f->sis->academicDates()->commit($f->curriculum->student, $section, $date['review_token']);
        try {
            $f->review();
            self::fail('A fresh graduation review now lacks required completion evidence.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }
        $result = $this->read($f);
        self::assertSame(
            GraduationSchema::hash($review['summary']['progress']),
            GraduationSchema::hash($result['summary']),
        );
        self::assertTrue($result['eligible']);
        $journal = $f->sis->sql->rows('sis_history_events');
        $checked = $f->service->verifyEvaluation($f->curriculum->student, $f->curriculum->assignment, 1);
        self::assertSame([
            'student_id' => $result['student_id'],
            'pursuit_id' => $result['pursuit_id'],
            'channel' => 'staff',
            'version' => 1,
            'recorded_at' => $result['recorded_at'],
            'verified' => true,
        ], $checked);
        $audit = $f->sis->sql->rows('sis_audit', ['action' => 'graduation.evaluation_verification_checked']);
        self::assertSame([$f->curriculum->assignment->value], array_column($audit, 'subject_id'));
        self::assertSame($journal, $f->sis->sql->rows('sis_history_events'));
        $restored = $f->sis->academicDates()->review(
            $f->curriculum->student,
            $section,
            new EntityId($row['source_id']),
            '2026-08-02',
            3,
            'Fictional verified replacement completion evidence.'
        );
        $f->sis->academicDates()->commit($f->curriculum->student, $section, $restored['review_token']);
        $fresh = $f->review();
        $f->confirm($fresh);
        $f->confirm($f->review('confer'));
        $conferral = $f->sis->graduationReader()->load(
            $f->curriculum->student,
            $f->curriculum->assignment,
            new HistoryReadBudget(),
            3,
        )->selectedDecision();
        self::assertSame($fresh['operation_id'], $conferral['details']['eligibility_id']);
        self::assertNotSame($review['operation_id'], $conferral['details']['eligibility_id']);
        self::assertSame($result, $this->read($f));

        $criteria = ['id' => $review['operation_id']];
        $originalReceipt = $f->sis->sql->one('sis_history_operations', $criteria);
        self::assertNotNull($originalReceipt);
        $f->sis->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$review['operation_id']]);
        $before = $f->facts();
        try {
            $f->service->verifyEvaluation($f->curriculum->student, $f->curriculum->assignment, 1);
            self::fail('The original calculation was verified without its eligibility receipt.');
        } catch (CorruptHistoryException) {
            self::assertSame($before, $f->facts());
        } finally {
            $f->sis->sql->insert('sis_history_operations', $originalReceipt);
        }
        self::assertSame(
            $checked,
            $f->service->verifyEvaluation($f->curriculum->student, $f->curriculum->assignment, 1),
        );
    }

    public function testActualOwnerGetsOnlyCuratedOriginalSummaryAndStaffCannotUseOwnershipBypass(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $f->sis->access->actor = $f->sis->admissions->person(
            $f->sis->admissions->student($f->curriculum->student)->personId
        )->ownerUserId;
        $owner = $this->read($f, channel: 'owner');
        self::assertSame($f->curriculum->student->value, $owner['student_id']);
        self::assertSame($f->curriculum->assignment->value, $owner['pursuit_id']);
        self::assertSame('owner', $owner['channel']);
        self::assertArrayNotHasKey('institutional_review', $owner);
        $encoded = json_encode($owner, JSON_THROW_ON_ERROR);
        $private = ['source_references', 'context_hash', 'inputs', 'reason', 'actor', 'operation_id', 'review_token'];
        foreach ($private as $key) {
            self::assertStringNotContainsString('"' . $key . '"', $encoded);
        }
        self::assertStringNotContainsString('Fictional reviewed graduation evidence.', $encoded);
        $f->sis->access->actor = $f->sis->user();
        $this->expectException(AccessDeniedException::class);
        $this->read($f, channel: 'owner');
    }

    public function testReadRequiresStudentAccessAndOneIndependentGraduationDuty(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $f->sis->access->staff = false;
        foreach ([GraduationService::REVIEW, GraduationService::CONFER] as $duty) {
            $f->sis->access->grants = ['sis:student:read', $duty];
            self::assertTrue($this->read($f)['eligible']);
        }
        foreach ([['sis:student:read'], [GraduationService::REVIEW], []] as $grants) {
            $f->sis->access->grants = $grants;
            $before = $f->facts();
            try {
                $this->read($f);
                self::fail('A required duty was missing.');
            } catch (AccessDeniedException) {
                self::assertSame($before, $f->facts());
            }
        }
        $f->sis->access->grants = ['sis:student:read'];
        self::assertNull($f->service->timeline(
            $f->curriculum->student,
            $f->curriculum->assignment,
            'staff'
        )['items'][0]['evaluation_version']);
    }

    public function testInvalidMissingAndNonEligibilityVersionsAndUnknownChannelsFailClosed(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $f->confirm($f->review('confer'));
        foreach ([0, 2001, 2, 3] as $version) {
            $before = $f->facts();
            try {
                $this->read($f, $version);
                self::fail('Only an existing eligibility event can be selected.');
            } catch (ValidationException | RecordNotFoundException $exception) {
                self::assertInstanceOf($version < 1 || $version > 2000
                    ? ValidationException::class : RecordNotFoundException::class, $exception);
                self::assertSame($before, $f->facts());
            }
        }
        $this->expectException(AccessDeniedException::class);
        $this->read($f, channel: 'eligibility');
    }

    public function testRequiredAuditFailureAndRoutingTamperingRollBackReads(): void
    {
        foreach (['failure', 'routing', 'permission', 'append', 'receipt'] as $mode) {
            $f = new GraduationFixture();
            $review = $f->review();
            $f->confirm($review);
            $audit = new class ($f, $mode, $review['operation_id']) implements AuditTrail {
                public function __construct(
                    private GraduationFixture $fixture,
                    private string $mode,
                    private string $operation,
                ) {
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    $this->fixture->sis->audit->record($actor, $action, $subject);
                    match ($this->mode) {
                        'failure' => throw new \RuntimeException('Fictional unavailable audit.'),
                        'routing' => $this->fixture->sis->sql->update(
                            'sis_graduation_cases',
                            ['source_hash' => str_repeat('0', 64)], ['id' => $subject->value]
                        ),
                        'permission' => $this->fixture->sis->access->staff = false,
                        'append' => $this->fixture->confirm($this->fixture->review()),
                        'receipt' => $this->fixture->sis->sql->update(
                            'sis_history_operations',
                            ['sealed_receipt' => 'fictional invalid graduation evaluation receipt'],
                            ['id' => $this->operation],
                        ),
                    };
                }
                public function forSubject(EntityId $subject): array
                {
                    return [];
                }
            };
            $before = $f->facts();
            try {
                $f->service($audit)->verifyEvaluation($f->curriculum->student, $f->curriculum->assignment, 1);
                self::fail('Failed final verification must return no private result.');
            } catch (\RuntimeException $exception) {
                self::assertSame(match ($mode) {
                    'failure' => \RuntimeException::class,
                    'routing', 'receipt' => CorruptHistoryException::class,
                    'permission' => AccessDeniedException::class,
                    'append' => \Domain\Shared\Exception\ConcurrentModificationException::class,
                }, $exception::class);
                self::assertSame($before, $f->facts());
            }
        }
    }

    public function testOwnershipMovementDuringRequiredAuditRollsBackAndWrongPursuitIsDenied(): void
    {
        $f = new GraduationFixture();
        $other = $f->anotherCandidate();
        $f->confirm($f->review());
        try {
            $f->service->evaluation($other->curriculum->student, $f->curriculum->assignment, 1, 'staff');
            self::fail('A historical version cannot be selected under another student.');
        } catch (RecordNotFoundException) {
            self::assertTrue(true);
        }
        $person = $f->sis->admissions->person($f->sis->admissions->student($f->curriculum->student)->personId);
        $replacement = $f->sis->user();
        $f->sis->access->actor = $person->ownerUserId;
        $audit = new class ($f, $person->id, $replacement) implements AuditTrail {
            public function __construct(
                private GraduationFixture $fixture,
                private EntityId $person,
                private EntityId $replacement,
            ) {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                $this->fixture->sis->audit->record($actor, $action, $subject);
                $this->fixture->sis->sql->update(
                    'sis_persons',
                    ['owner_user_id' => $this->replacement->value],
                    ['id' => $this->person->value]
                );
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $before = $f->facts();
        try {
            $f->service($audit)->evaluation($f->curriculum->student, $f->curriculum->assignment, 1, 'owner');
            self::fail('A moved owner cannot receive private original evidence.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $f->facts());
            self::assertSame($person->ownerUserId->value, $f->sis->admissions->person($person->id)->ownerUserId->value);
        }
    }

    private function read(GraduationFixture $fixture, int $version = 1, string $channel = 'staff'): array
    {
        return $fixture->service->evaluation(
            $fixture->curriculum->student,
            $fixture->curriculum->assignment,
            $version,
            $channel
        );
    }
}
