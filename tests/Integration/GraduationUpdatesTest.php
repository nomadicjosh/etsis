<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Graduation\Repository\GraduationUpdatesRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlGraduationUpdatesRepository;
use Infrastructure\Persistence\Repository\SqlNotificationEmailRepository;
use PHPUnit\Framework\TestCase;
use Tests\Support\GraduationFixture;

final class GraduationUpdatesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/GraduationFixture.php';
    }

    private function owner(GraduationFixture $f): EntityId
    {
        $person = $f->sis->admissions->student($f->curriculum->student)->personId;
        $owner = $f->sis->admissions->person($person)->ownerUserId;
        $f->sis->access->actor = $owner;
        $f->sis->access->staff = false;
        return $owner;
    }

    public function testAcceptedEligibilityNotifiesOnlyItsOwnerAndDeletionNeverChangesAcademicHistory(): void
    {
        $f = new GraduationFixture();
        $staff = $f->sis->access->actor;
        self::assertSame([], $f->sis->sql->rows('sis_graduation_updates'));
        $review = $f->review();
        self::assertSame([], $f->sis->sql->rows('sis_graduation_updates'));
        $receipt = $f->confirm($review);
        $row = $f->sis->sql->rows('sis_graduation_updates')[0];
        self::assertSame('eligibility', $row['status']);
        foreach (['reason', 'snapshot', 'credential', 'title', 'attested', 'review_token'] as $private) {
            self::assertArrayNotHasKey($private, $row);
        }
        $this->owner($f);
        $updates = $f->updates();
        $notice = new EntityId($row['id']);
        $page = $updates->page();
        self::assertCount(1, $page['items']);
        self::assertArrayNotHasKey('student_id', $page['items'][0]);
        self::assertArrayNotHasKey('pursuit_id', $page['items'][0]);
        $detail = $updates->detail($notice);
        self::assertSame($f->curriculum->student->value, $detail['student_id']);
        self::assertSame($f->curriculum->assignment->value, $detail['pursuit_id']);
        self::assertTrue($detail['eligibility']['eligible']);
        self::assertNull($detail['credential']);
        self::assertSame(1, $detail['version']);
        self::assertSame($notice->value, $detail['notice_id']);
        self::assertStringNotContainsString('Fictional reviewed graduation evidence.', json_encode($detail));
        $before = $f->facts();
        $updates->read($notice, 1);
        self::assertSame([], $updates->page()['items']);
        self::assertCount(1, $updates->page(false)['items']);
        $updates->delete($notice, 1);
        self::assertSame([], $f->sis->sql->rows('sis_graduation_updates'));
        // A retried deletion of the absent notice succeeds without a change.
        $updates->delete($notice, 1);
        self::assertSame([], $f->sis->sql->rows('sis_graduation_updates'));
        self::assertSame($before['sis_history_events'], $f->facts()['sis_history_events']);
        self::assertSame($before['sis_graduation_cases'], $f->facts()['sis_graduation_cases']);
        $f->sis->access->actor = $staff;
        $f->sis->access->staff = true;
        $f->sis->clock->time = $f->sis->clock->now()->modify('+2 days');
        self::assertSame($receipt, $f->confirm($review));
        $f->sis->graduationReader()->load(
            $f->curriculum->student,
            $f->curriculum->assignment,
            new \Domain\Shared\EventSourcing\HistoryReadBudget(),
        );
        self::assertSame([], $f->sis->sql->rows('sis_graduation_updates'));
    }

    public function testConferralCorrectionAndRevocationReplaceOnlyTheirOwnNoticeAndOriginalRetriesStaySilent(): void
    {
        $f = new GraduationFixture();
        $staff = $f->sis->access->actor;
        $f->confirm($f->review());
        $eligibility = $f->sis->sql->rows('sis_graduation_updates')[0];
        $conferral = $f->review('confer');
        $receipt = $f->confirm($conferral);
        $awarded = $f->sis->sql->rows('sis_graduation_updates')[0];
        self::assertNotSame($eligibility['id'], $awarded['id']);
        self::assertSame('confer', $awarded['status']);
        $f->confirm($f->review('correct', [
            'title' => 'Fictional corrected credential', 'honors' => 'With distinction',
        ]));
        $corrected = $f->sis->sql->rows('sis_graduation_updates')[0];
        $this->owner($f);
        $detail = $f->updates()->detail(new EntityId($corrected['id']));
        self::assertSame(1, $detail['evaluation_version']);
        self::assertSame('With distinction', $detail['credential']['proposal']['honors']);
        $f->updates()->delete(new EntityId($awarded['id']), 2);
        self::assertSame([$corrected], $f->sis->sql->rows('sis_graduation_updates'));
        $f->sis->access->actor = $staff;
        $f->sis->access->staff = true;
        $f->confirm($f->review('revoke'));
        $revoked = $f->sis->sql->rows('sis_graduation_updates')[0];
        self::assertSame('revoke', $revoked['status']);
        self::assertSame($receipt, $f->confirm($conferral));
        self::assertSame([$revoked], $f->sis->sql->rows('sis_graduation_updates'));
        $this->owner($f);
        $detail = $f->updates()->detail(new EntityId($revoked['id']));
        self::assertSame(1, $detail['evaluation_version']);
        self::assertNull($detail['credential']);
        self::assertTrue($detail['ever_awarded']);
        self::assertCount(1, $f->updates()->page()['items']);
    }

    public function testNotificationListRefusesAnOutcomeThatDiffersFromTheProtectedDecision(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new \Tests\Support\WorkflowRecoveryFixture();
        try {
            $f = new GraduationFixture(sis: $workflow->sis);
            $f->confirm($f->review());
            $notice = $f->sis->sql->rows('sis_graduation_updates')[0];
            $this->owner($f);
            self::assertSame('eligibility', $f->updates()->page()['items'][0]['status']);
            $f->sis->sql->update('sis_graduation_updates', ['status' => 'confer'], ['id' => $notice['id']]);
            $before = $f->facts();
            try {
                $f->updates()->page();
                self::fail('The notification list showed an outcome that was never accepted.');
            } catch (ConcurrentModificationException) {
                self::assertSame($before, $f->facts());
            }
        } finally {
            $workflow->close();
        }
    }

    public function testStaffPermissionCannotReadSomeoneElsesNoticeAndOwnershipChangesNeverTransferIt(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $notice = new EntityId($f->sis->sql->rows('sis_graduation_updates')[0]['id']);
        foreach ([true, false] as $staff) {
            $f->sis->access->staff = $staff;
            try {
                $f->updates()->detail($notice);
                self::fail('A non-owner read graduation details.');
            } catch (AccessDeniedException) {
                self::assertCount(1, $f->sis->sql->rows('sis_graduation_updates'));
            }
        }
        $this->owner($f);
        $person = $f->sis->admissions->student($f->curriculum->student)->personId;
        $replacement = $f->sis->user();
        $f->sis->sql->update('sis_persons', ['owner_user_id' => $replacement->value], ['id' => $person->value]);
        $f->sis->access->actor = $replacement;
        self::assertSame([], $f->updates()->page()['items']);
        $this->expectException(AccessDeniedException::class);
        $f->updates()->detail($notice);
    }

    public function testFailureSavingTheNoticeAndItsEmailRollsBackTheCredentialAndPursuitClosure(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $person = $f->sis->admissions->person($f->sis->admissions->student($f->curriculum->student)->personId);
        (new SqlNotificationEmailRepository($f->sis->sql))->savePreferences($person->id, 0, [
            'owner_user_id' => $person->ownerUserId->value,
            'enabled' => 1,
            'sealed_binding' => 'fictional-consent-fixture',
        ]);
        $inner = new SqlGraduationUpdatesRepository($f->sis->sql);
        $records = $this->createMock(GraduationUpdatesRepository::class);
        $records->expects(self::once())->method('replace')->willReturnCallback(static function (
            array $row,
        ) use ($inner): void {
            $inner->replace($row);
            throw new \RuntimeException('Fictional notification storage failure.');
        });
        $review = $f->review('confer');
        $before = $f->facts();
        try {
            $f->confirm($review, $f->service(updates: $records));
            self::fail('An incomplete notification write committed the credential.');
        } catch (\RuntimeException $error) {
            self::assertSame('Fictional notification storage failure.', $error->getMessage());
            self::assertSame($before, $f->facts());
        }
    }

    public function testDetailRechecksTheProtectedGraduationSourceAfterRequiredAudit(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $notice = new EntityId($f->sis->sql->rows('sis_graduation_updates')[0]['id']);
        $this->owner($f);
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(static function () use ($f): void {
            $f->sis->sql->update('sis_graduation_cases', ['source_hash' => str_repeat('0', 64)], [
                'id' => $f->curriculum->assignment->value,
            ]);
        });
        $before = $f->facts();
        try {
            $f->updates($audit)->detail($notice);
            self::fail('A changed graduation source was disclosed.');
        } catch (CorruptHistoryException) {
            self::assertSame($before, $f->facts());
        }
    }

    public function testARepositoryThatLeavesTheOldNoticeCannotCompleteANewConferral(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $inner = new SqlGraduationUpdatesRepository($f->sis->sql);
        $records = $this->createMock(GraduationUpdatesRepository::class);
        $records->expects(self::once())->method('replace');
        $records->method('current')->willReturnCallback($inner->current(...));
        $review = $f->review('confer');
        $before = $f->facts();
        try {
            $f->confirm($review, $f->service(updates: $records));
            self::fail('The new credential committed with an earlier notification reference.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($before, $f->facts());
        }
    }

    public function testVerifiedOwnerConsentQueuesGenericEmailAndReadingOrReplacingTheNoticeCancelsOldWork(): void
    {
        require_once dirname(__DIR__) . '/Support/EmailVerificationFixture.php';
        $email = new \Tests\Support\EmailVerificationFixture();
        $s = $email->sis;
        $staff = $s->user();
        $s->access->actor = $staff;
        $s->access->staff = true;
        $f = new GraduationFixture(sis: $s, person: $s->admissions->person($email->person));
        $f->confirm($eligibility = $f->review());
        self::assertSame([], $s->sql->rows('sis_notification_emails'));
        $this->owner($f);
        $email->service()->request(0);
        $email->service()->confirm($email->token());
        $email->sent = [];
        $records = new SqlNotificationEmailRepository($s->sql);
        $service = new \Domain\Communications\Service\NotificationEmailService(
            $records,
            $s->admissions,
            $s->access,
            $s->transactions,
            $s->audit,
            $s->dropCipher,
            $email->service(),
            $email,
            $s->clock,
        );
        $service->save($email->person, 0, true);
        self::assertSame([], $s->sql->rows('sis_notification_emails'));
        $s->access->actor = $staff;
        $s->access->staff = true;
        $f->confirm($eligibility);
        self::assertSame([], $s->sql->rows('sis_notification_emails'));
        $f->confirm($conferral = $f->review('confer'));
        $job = $s->sql->rows('sis_notification_emails')[0];
        self::assertSame('graduation', $job['source_kind']);
        self::assertSame(['id' => $job['notice_id'], 'revision' => 2], $records->source($job));
        foreach (['Bachelor', 'Fictional', 'subject', 'body', '@'] as $private) {
            self::assertStringNotContainsString($private, json_encode($job));
        }
        $worker = new \Domain\Communications\Service\NotificationEmailWorker(
            $records,
            $service,
            $email,
            $s->transactions,
            $s->clock,
            $email,
        );
        $history = $s->sql->rows('sis_history_events');
        self::assertSame(1, $worker->run()['sent']);
        self::assertCount(1, $email->sent);
        self::assertSame('A new campus update is available', $email->sent[0][2]);
        self::assertStringNotContainsString('Bachelor', $email->sent[0][3]);
        self::assertSame($history, $s->sql->rows('sis_history_events'));
        $f->confirm($f->review('correct', ['title' => 'Fictional amended credential', 'honors' => '']));
        $old = $s->sql->rows('sis_notification_emails')[0];
        $f->confirm($f->review('revoke'));
        $replacement = $s->sql->rows('sis_notification_emails');
        self::assertCount(1, $replacement);
        self::assertNotSame($old['notice_id'], $replacement[0]['notice_id']);
        self::assertNull($records->source($old));
        $this->owner($f);
        $f->updates()->read(new EntityId($replacement[0]['notice_id']), 4);
        self::assertSame([], $s->sql->rows('sis_notification_emails'));
        self::assertSame(0, $worker->run()['examined']);
        self::assertCount(1, $email->sent);
    }
}
