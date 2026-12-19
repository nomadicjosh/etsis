<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Registration\Service\EnrollmentUpdatesService;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Identity\RandomInstitutionalIdGenerator;
use Infrastructure\Persistence\Repository\SqlEnrollmentUpdatesRepository;
use Infrastructure\Persistence\Repository\SqlPersonAccountRepository;
use PHPUnit\Framework\TestCase;
use SisFixture;
use Tests\Support\EnrollmentReinstatementFixture;

final class EnrollmentUpdatesTest extends TestCase
{
    private ?\Tests\Support\WorkflowRecoveryFixture $native = null;

    protected function tearDown(): void
    {
        $this->native?->close();
    }

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/EnrollmentReinstatementFixture.php';
    }

    private function service(SisFixture $s, ?AuditTrail $audit = null): EnrollmentUpdatesService
    {
        return new EnrollmentUpdatesService(
            new SqlEnrollmentUpdatesRepository($s->sql),
            new SqlPersonAccountRepository($s->sql, $s->admissions, new RandomInstitutionalIdGenerator()),
            $s->admissions,
            $s->registration,
            $s->enrollmentLedger(),
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            $s->waitlistLedger(),
        );
    }

    private function facts(SisFixture $s): array
    {
        return array_map($s->sql->rows(...), ['sis_history_events', 'sis_history_streams', 'sis_history_operations',
            'sis_registration_streams', 'sis_registration_decisions', 'sis_enrollments', 'sis_academic_credits',
            'sis_student_accounts', 'sis_account_entries', 'sis_account_balances', 'sis_enrollment_updates']);
    }

    public function testRegistrationCreatesOnlyMinimizedOwnerNoticeAndReadDeletePreserveAllBusinessFacts(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $section = $s->section(25, 0);
        $enrollment = $s->service->register($student->id, $section->id);
        $service = $this->service($s);
        $page = $service->page();
        self::assertCount(1, $page['items']);
        $notice = $page['items'][0];
        self::assertSame('registered', $notice['status']);
        self::assertSame(1, $notice['revision']);
        $private = ['student_id', 'person_id', 'owner_user_id', 'decision_id', 'enrollment_id', 'reason', 'fee_minor'];
        foreach ($private as $key) {
            self::assertArrayNotHasKey($key, $notice);
        }
        $before = $this->facts($s);
        $service->read(new EntityId($notice['id']), $notice['revision']);
        $read = $service->notice(new EntityId($notice['id']));
        self::assertSame([
            'unread' => false,
            'notice_id' => $notice['id'],
            'revision' => $notice['revision'],
            'status' => 'registered',
            'student_id' => $student->id->value,
            'enrollment_id' => $enrollment->id->value,
        ], $read);
        self::assertSame([], $service->page()['items']);
        self::assertFalse($service->page(false)['items'][0]['unread']);
        $service->delete(new EntityId($notice['id']), $notice['revision']);
        self::assertSame([], $s->sql->rows('sis_enrollment_updates'));
        $outcome = $service->ownerOutcome($student->id, $enrollment->id);
        self::assertSame([
            'enrollment_id', 'student_id', 'course_code', 'course_title', 'section_code', 'label_source',
            'term_code', 'status', 'effective_at',
        ], array_keys($outcome));
        self::assertSame('registered', $outcome['status']);
        self::assertSame('current_course', $outcome['label_source']);
        array_pop($before);
        $after = $this->facts($s);
        array_pop($after);
        self::assertSame($before, $after);
        self::assertSame($enrollment->id->value, $s->service->register($student->id, $section->id)->id->value);
        self::assertSame([], $service->page(false)['items']);
    }

    public function testEnrollmentStatusKeepsTheRegistrationLabelsWhenCurrentCodesChange(): void
    {
        $f = new EnrollmentReinstatementFixture();
        $s = $f->sis;
        $service = $this->service($s);
        $s->access->actor = $s->admissions->person($f->student->personId)->ownerUserId;
        $original = $service->ownerOutcome($f->student->id, $f->enrollment->id);
        self::assertSame('accepted', $original['label_source']);
        self::assertSame('withdrawn', $original['status']);
        $s->sql->update('sis_terms', ['code' => 'NEWTERM'], ['id' => $f->section->termId->value]);
        $s->sql->update('sis_sections', ['code' => 'NEWSECTION'], ['id' => $f->section->id->value]);
        $s->sql->update('sis_courses', ['title' => 'New catalog title'], ['id' => $f->section->courseId->value]);
        $before = $this->facts($s);
        self::assertSame($original, $service->ownerOutcome($f->student->id, $f->enrollment->id));
        self::assertSame($before, $this->facts($s));
    }

    public function testAnUnverifiedWaitlistProjectionCannotLinkAnOrdinaryEnrollment(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $section = $s->section(25, 0);
        $enrollment = $s->service->register($student->id, $section->id);
        $s->access->actor = $s->admissions->person($student->personId)->ownerUserId;
        $service = $this->service($s);
        $verified = $service->ownerOutcome($student->id, $enrollment->id);
        self::assertArrayNotHasKey('waitlist_entry_id', $verified);
        $s->sql->insert('sis_waitlist_entries', [
            'id' => EntityId::generate()->value,
            'section_id' => $section->id->value,
            'student_id' => $student->id->value,
            'person_id' => $student->personId->value,
            'position' => 1,
            'policy_position' => 1,
            'status' => 'registered',
            'enrollment_id' => $enrollment->id->value,
        ]);
        $before = $this->facts($s);
        self::assertSame($verified, $service->ownerOutcome($student->id, $enrollment->id));
        self::assertSame($before, $this->facts($s));
    }

    public function testEarlyDropReplacesNoticeWhileRetainingHistoryAndOriginalRetryDoesNotRecreateIt(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $section = $s->section(25, 0);
        $enrollment = $s->service->register($student->id, $section->id);
        $service = $this->service($s);
        $old = $service->page()['items'][0];
        $review = $s->drops->review($student->id, $section->id);
        $confirm = static fn(): array => $s->drops->commit(
            $student->id,
            $section->id,
            $enrollment->id,
            $review['version'],
            new EntityId($review['operation_id']),
            $review['revision'],
            $review['effective_on']
        );
        $result = $confirm();
        self::assertTrue($result['academic_records_removed']);
        $notice = $service->page()['items'][0];
        self::assertSame('dropped', $notice['status']);
        self::assertNotSame($old['id'], $notice['id']);
        $service->delete(new EntityId($old['id']), $old['revision']);
        self::assertCount(1, $service->page()['items']);
        self::assertNull($s->registration->enrollment($student->id, $section->id));
        $service->read(new EntityId($notice['id']), $notice['revision']);
        $service->delete(new EntityId($notice['id']), $notice['revision']);
        $facts = $this->facts($s);
        $outcome = $service->ownerOutcome($student->id, $enrollment->id);
        self::assertSame('dropped', $outcome['status']);
        self::assertSame($section->id->value, $outcome['new_registration_section_id']);
        self::assertSame($facts, $this->facts($s));
        self::assertSame($result, $confirm());
        self::assertSame($facts, $this->facts($s));
    }

    public function testRemovedChargeReadSeparatesAZeroFeeAndRequiresBothDuties(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $section = $s->section(25, 0);
        $enrollment = $s->service->register($student->id, $section->id);
        $s->service->drop($student->id, $section->id);
        $before = $this->facts($s);
        $read = fn () => $s->service->removedCourseCharge($student->id, $enrollment->id);
        $s->access->staff = false;
        $s->access->grants = ['sis:registration:manage'];
        try {
            $read();
            self::fail('The original charge was exposed without Finance read authority.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $this->facts($s));
        }
        $s->access->grants[] = 'sis:finance:read';
        self::assertSame('none', $read()['course_charge']);
        self::assertFalse($read()['cash_refund_issued']);
        self::assertSame($before, $this->facts($s));
    }

    public function testChargeComparisonRequiresTwoOrderedRemovalsForOneStudentAndSection(): void
    {
        $s = new SisFixture();
        $student = $s->student()->id;
        $section = $s->section()->id;
        $remove = static function (EntityId $owner, EntityId $offering) use ($s): EntityId {
            $enrollment = $s->service->register($owner, $offering)->id;
            $s->service->drop($owner, $offering);
            return $enrollment;
        };
        $first = $remove($student, $section);
        $second = $remove($student, $section);
        $foreign = $remove($s->student()->id, $section);
        $unrelated = $remove($student, $s->section()->id);
        $active = $s->service->register($student, $section)->id;
        $before = $this->facts($s);
        $original = $s->service->removedCourseCharge($student, $first);
        $later = $s->service->removedCourseCharge($student, $second);
        $s->access->staff = false;
        $s->access->grants = ['sis:registration:manage', 'sis:finance:read'];
        $pair = $s->service->compareRemovedCharges($student, $first, $second);
        self::assertSame(['original' => $original, 'later' => $later], $pair);
        self::assertSame('reversed', $later['course_charge']);
        self::assertArrayNotHasKey('operation_id', $original);
        $audit = $s->sql->rows('sis_audit', ['action' => 'registration.removed_course_charge_read']);
        self::assertCount(4, $audit);
        foreach ([$first, $foreign, $unrelated, $active] as $other) {
            try {
                $s->service->compareRemovedCharges($student, $second, $other);
                self::fail('Charge evidence escaped the selected pair of early drops.');
            } catch (RecordNotFoundException) {
                self::assertSame($audit, $s->sql->rows('sis_audit', [
                    'action' => 'registration.removed_course_charge_read',
                ]));
            }
        }
        foreach (['sis:registration:manage', 'sis:finance:read'] as $grant) {
            $s->access->grants = [$grant];
            try {
                $s->service->compareRemovedCharges($student, $first, $second);
                self::fail('A single permission exposed two private charge decisions.');
            } catch (AccessDeniedException) {
                self::assertSame($before, $this->facts($s));
            }
        }
    }

    public function testWithdrawalAndReinstatementCoalesceAndDeletedAcceptedRetriesStaySilent(): void
    {
        $f = new EnrollmentReinstatementFixture();
        $s = $f->sis;
        $service = $this->service($s);
        $staff = $s->access->actor;
        $owner = $s->admissions->person($f->student->personId)->ownerUserId;
        $s->access->actor = $owner;
        $withdrawn = $service->page()['items'][0];
        self::assertSame('withdrawn', $withdrawn['status']);
        $s->access->actor = $staff;
        $summary = $s->enrollmentLedger()->summary($f->enrollment->id);
        $sequence = $summary['items'][1]['section_sequence'];
        $charge = $s->service->withdrawalCourseCharge($f->student->id, $f->enrollment->id, $sequence);
        self::assertSame('kept', $charge['course_charge']);
        self::assertNull($charge['withdrawal_credit']);
        $review = $f->review();
        $result = $f->confirm($review);
        $s->access->actor = $owner;
        $restored = $service->page()['items'][0];
        self::assertSame('reinstated', $restored['status']);
        self::assertNotSame($withdrawn['id'], $restored['id']);
        $service->read(new EntityId($restored['id']), $restored['revision']);
        $service->delete(new EntityId($restored['id']), $restored['revision']);
        $facts = $this->facts($s);
        $s->access->actor = $staff;
        self::assertSame($charge, $s->service->withdrawalCourseCharge($f->student->id, $f->enrollment->id, $sequence));
        self::assertSame($result, $f->confirm($review));
        self::assertSame($facts, $this->facts($s));
        $s->access->actor = $owner;
        self::assertSame([], $service->page(false)['items']);
    }

    public function testAnotherAccountAndRelinkingCannotReadOrDeleteOriginalPrivateNotices(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $s->service->register($student->id, $s->section(25, 0)->id);
        $notice = $this->service($s)->page()['items'][0];
        $other = $s->user();
        $otherStudent = $s->student($other);
        $s->access->actor = $other;
        $service = $this->service($s);
        self::assertSame([], $service->page(false)['items']);
        $service->delete(new EntityId($notice['id']), $notice['revision']);
        self::assertCount(1, $s->sql->rows('sis_enrollment_updates'));
        $s->sql->update('sis_persons', ['owner_user_id' => null], ['id' => $otherStudent->personId->value]);
        $s->sql->update('sis_persons', ['owner_user_id' => $other->value], ['id' => $student->personId->value]);
        self::assertSame([], $service->page(false)['items']);
        try {
            $service->notice(new EntityId($notice['id']));
            self::fail('A relinked account read the original notice.');
        } catch (AccessDeniedException) {
        }
        $this->expectException(AccessDeniedException::class);
        $service->read(new EntityId($notice['id']), $notice['revision']);
    }

    public function testEnrollmentNoticePageVerifiesTheNextDecisionBeforeOfferingContinuation(): void
    {
        if (getenv('ETSIS_WORKFLOW_NATIVE_QUALIFICATION') === '1') {
            require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
            $this->native = new \Tests\Support\WorkflowRecoveryFixture();
        }
        $s = $this->native?->sis ?? new SisFixture();
        $student = $s->student();
        $section = $s->section(fee: 0);
        for ($index = 0; $index < 21; $index++) {
            $s->service->register($student->id, $section->id);
            $s->drops->drop($student->id, $section->id);
        }
        $service = $this->service($s);
        $first = $service->page();
        self::assertCount(20, $first['items']);
        $next = $service->page(afterAt: $first['next']['at'], after: new EntityId($first['next']['id']));
        self::assertCount(1, $next['items']);
        self::assertNull($next['next']);
        $s->sql->update('sis_enrollment_updates', ['decision_id' => EntityId::generate()->value], [
            'id' => $next['items'][0]['id'],
        ]);
        $this->expectException(CorruptHistoryException::class);
        $service->page();
    }

    public function testForgedDecisionCannotBeMarkedReadButItsOperationalNoticeCanBeDeleted(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $s->service->register($student->id, $s->section(25, 0)->id);
        $service = $this->service($s);
        $notice = $service->page()['items'][0];
        $s->sql->update(
            'sis_enrollment_updates',
            ['decision_id' => EntityId::generate()->value],
            ['id' => $notice['id']],
        );
        $history = \EventStoreFixture::historyDigest($s->sql);
        try {
            $service->page();
            self::fail('A forged decision appeared in the course-registration notice list.');
        } catch (CorruptHistoryException) {
            self::assertSame($history, \EventStoreFixture::historyDigest($s->sql));
        }
        try {
            $service->read(new EntityId($notice['id']), $notice['revision']);
            self::fail('A forged source was accepted.');
        } catch (CorruptHistoryException) {
            self::assertTrue(true);
        }
        try {
            $service->notice(new EntityId($notice['id']));
            self::fail('A forged source was shown.');
        } catch (CorruptHistoryException) {
            self::assertTrue(true);
        }
        self::assertNull($s->sql->rows('sis_enrollment_updates')[0]['read_at']);
        $service->delete(new EntityId($notice['id']), $notice['revision']);
        self::assertSame($history, \EventStoreFixture::historyDigest($s->sql));
    }

    public function testRequiredAuditFailureRollsBackAcceptedRegistrationAndNotificationTogether(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $section = $s->section(25, 0);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willThrowException(new \RuntimeException('Fictional audit failure.'));
        $before = $this->facts($s);
        try {
            $s->courseRegistrationService($audit)->register($student->id, $section->id);
            self::fail('A partial registration survived.');
        } catch (\RuntimeException $error) {
            self::assertSame('Fictional audit failure.', $error->getMessage());
        }
        self::assertSame($before, $this->facts($s));
    }

    public function testNotificationChangesDuringRequiredAuditRollBackTheWholeRegistration(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $section = $s->section(25, 0);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function () use ($s): void {
            $row = $s->sql->rows('sis_enrollment_updates')[0];
            $s->sql->update('sis_enrollment_updates', ['status' => 'withdrawn'], ['id' => $row['id']]);
        });
        $before = $this->facts($s);
        try {
            $s->courseRegistrationService($audit)->register($student->id, $section->id);
            self::fail('Changed notification metadata survived.');
        } catch (ConcurrentModificationException) {
            self::assertTrue(true);
        }
        self::assertSame($before, $this->facts($s));
    }

    public function testReadAndDeleteAuditFailurePreserveNoticeAndOriginalFacts(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $s->service->register($student->id, $s->section(25, 0)->id);
        $notice = $this->service($s)->page()['items'][0];
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willThrowException(new \RuntimeException('Fictional audit failure.'));
        $service = $this->service($s, $audit);
        $before = $this->facts($s);
        foreach (['read', 'delete'] as $action) {
            try {
                $service->{$action}(new EntityId($notice['id']), $notice['revision']);
                self::fail('A partial notification mutation survived.');
            } catch (\RuntimeException $error) {
                self::assertSame('Fictional audit failure.', $error->getMessage());
            }
            self::assertSame($before, $this->facts($s));
        }
    }
}
