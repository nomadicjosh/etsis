<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAdmissionUpdatesRepository;
use PHPUnit\Framework\TestCase;
use Tests\Support\NotificationEmailFixture;

final class NotificationEmailTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/NotificationEmailFixture.php';
    }

    public function testExplicitVerifiedConsentQueuesOnlyFutureNoticesAndGenericDeliveryDeletesOperationalWork(): void
    {
        $f = new NotificationEmailFixture();
        $e = $f->email;
        $history = $f->sis->sql->rows('sis_history_events');
        self::assertFalse($f->service()->view($e->person)['enabled']);
        self::assertSame([], $f->sis->sql->rows('sis_notification_email_preferences'));
        $f->notice();
        self::assertSame([], $f->sis->sql->rows('sis_notification_emails'));
        $enabled = $f->enable();
        self::assertTrue($enabled['current']);
        self::assertSame([], $enabled['jobs']);
        self::assertSame($enabled, $f->service()->save($e->person, 1, true));
        $f->notice();
        $job = $f->job();
        $raw = json_encode($job, JSON_THROW_ON_ERROR);
        foreach (['proof@example.invalid', 'recipient', 'body', 'subject', 'Fictional'] as $secret) {
            self::assertStringNotContainsString($secret, $raw);
        }
        self::assertSame(1, $f->worker()->run()['sent']);
        self::assertSame([], $f->sis->sql->rows('sis_notification_emails'));
        self::assertCount(1, $e->sent);
        self::assertSame('proof@example.invalid', $e->sent[0][1]);
        self::assertSame('A new campus update is available', $e->sent[0][2]);
        self::assertSame(
            "Sign in to your campus account to review your notifications.\n\nhttps://campus.example.invalid/portal/",
            $e->sent[0][3],
        );
        self::assertSame(0, $f->worker()->run()['examined']);
        self::assertCount(1, $f->sis->sql->rows('sis_admission_updates'));
        self::assertSame($history, $f->sis->sql->rows('sis_history_events'));
    }

    public function testTheBusSavesConsentAndTheViewReturnsWhatTheSaveReturned(): void
    {
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $f = new NotificationEmailFixture();
        $service = $f->service();
        $buses = new \ServiceBuses($service);
        $person = $f->email->person;
        $buses->commands()->execute(
            new \Domain\Communications\Command\SaveNotificationEmailCommand($person, 0, true),
        );
        $audit = $f->sis->sql->rows('sis_audit', [], 500);
        $read = $buses->queries()->execute(new \Domain\Communications\Query\NotificationEmailQuery($person));
        self::assertSame($audit, $f->sis->sql->rows('sis_audit', [], 500));
        self::assertTrue($read['current']);
        self::assertSame($service->save($person, 1, true), $read);
        self::assertStringNotContainsString('proof@example.invalid', json_encode($read, JSON_THROW_ON_ERROR));
    }

    public function testUnverifiedOwnerCannotOptInAndStaffCanOnlyDisableWithoutSeeingJobs(): void
    {
        $f = new NotificationEmailFixture(false);
        try {
            $f->enable();
            self::fail('Unverified consent was accepted.');
        } catch (\DomainException) {
            self::assertSame([], $f->sis->sql->rows('sis_notification_email_preferences'));
        }
        $f->email->service()->request(0);
        $f->email->service()->confirm($f->email->token());
        $f->enable();
        $f->notice();
        $f->sis->access->actor = $f->sis->user();
        $f->sis->access->staff = true;
        $view = $f->service()->view($f->email->person);
        self::assertFalse($view['own']);
        self::assertSame([], $view['jobs']);
        self::assertNull($view['verification_url']);
        try {
            $f->service()->save($f->email->person, 1, true);
            self::fail('Staff opted somebody else in.');
        } catch (AccessDeniedException) {
            self::assertTrue($f->service()->view($f->email->person)['enabled']);
        }
        self::assertFalse($f->service()->save($f->email->person, 1, false)['enabled']);
        self::assertSame([], $f->sis->sql->rows('sis_notification_emails'));
        self::assertNull($f->records->preferences($f->email->person)['sealed_binding']);
    }

    public function testForeignPersonAndStaleConsentAreRejected(): void
    {
        $f = new NotificationEmailFixture();
        $f->enable();
        try {
            $f->service()->save($f->email->person, 0, false);
            self::fail('Stale consent overwrote current settings.');
        } catch (ConcurrentModificationException) {
            self::assertTrue($f->service()->view($f->email->person)['enabled']);
        }
        $f->sis->access->actor = $f->sis->user();
        $this->expectException(AccessDeniedException::class);
        $f->service()->view($f->email->person);
    }

    public function testReadingOldAdmissionRevisionDoesNotCancelNewRevisionButCurrentReadAndDeleteDo(): void
    {
        $f = new NotificationEmailFixture();
        $f->enable();
        $first = $f->notice();
        $f->notice();
        self::assertCount(1, $f->sis->sql->rows('sis_notification_emails'));
        self::assertSame(2, (int) $f->job()['notice_revision']);
        $r = new SqlAdmissionUpdatesRepository($f->sis->sql);
        $id = new EntityId($first['id']);
        $r->markRead($f->email->owner, $id, 1);
        self::assertCount(1, $f->sis->sql->rows('sis_notification_emails'));
        $r->markRead($f->email->owner, $id, 2);
        self::assertSame([], $f->sis->sql->rows('sis_notification_emails'));
        $f->notice();
        self::assertFalse($r->delete($f->email->owner, $id, 2));
        self::assertCount(1, $f->sis->sql->rows('sis_notification_emails'));
        self::assertTrue($r->delete($f->email->owner, $id, 3));
        self::assertSame([], $f->sis->sql->rows('sis_notification_emails'));
        self::assertSame(0, $f->worker()->run()['examined']);
        self::assertSame([], $f->email->sent);
    }

    public function testChangingEmailAwayAndBackRequiresNewVerificationAndExplicitConsent(): void
    {
        $f = new NotificationEmailFixture();
        $f->enable();
        $f->notice();
        $f->email->changeEmail('changed@example.invalid');
        $f->email->changeEmail('proof@example.invalid');
        self::assertFalse($f->service()->view($f->email->person)['current']);
        self::assertSame(1, $f->worker()->run()['cancelled']);
        self::assertSame([], $f->email->sent);
        $f->sis->clock->time = $f->sis->clock->time->modify('+2 minutes');
        $f->email->service()->request(1);
        $f->email->service()->confirm($f->email->token());
        self::assertFalse($f->service()->view($f->email->person)['current']);
        self::assertTrue($f->service()->save($f->email->person, 1, true)['current']);
        self::assertSame([], $f->sis->sql->rows('sis_notification_emails'));
    }

    public function testUncertainDeliveryRequiresOwnerAcknowledgmentAndCannotBeAutomaticallyRetried(): void
    {
        $f = new NotificationEmailFixture();
        $f->enable();
        $f->notice();
        $f->email->uncertain = true;
        self::assertSame(1, $f->worker()->run()['uncertain']);
        self::assertSame(0, $f->worker()->run()['examined']);
        $job = $f->job();
        $id = new EntityId($job['id']);
        try {
            $f->service()->manage($f->email->person, $id, (int) $job['version'], true, false);
            self::fail('Unacknowledged duplicate risk was accepted.');
        } catch (\DomainException) {
            self::assertSame('uncertain', $f->job()['state']);
        }
        $f->service()->manage($f->email->person, $id, (int) $job['version'], true, true);
        self::assertNotSame($job['attempt_id'], $f->job()['attempt_id']);
        $f->records->finish($id, (int) $job['version'] - 1, 'sent', 0);
        self::assertSame('queued', $f->job()['state']);
        $f->email->uncertain = false;
        self::assertSame(1, $f->worker()->run()['sent']);
        self::assertCount(2, $f->email->sent);
    }

    public function testInterruptedPreflightIsRecoverableButInterruptedSendingBecomesUncertain(): void
    {
        foreach ([false, true] as $sending) {
            $f = new NotificationEmailFixture();
            $f->enable();
            $f->notice();
            $row = $f->sis->transactions->run(fn () => $f->records->claim(1));
            if ($sending) {
                $f->records->beginSend(new EntityId($row['id']), (int) $row['version'], 1);
            }
            $result = $f->worker()->run();
            self::assertSame($sending ? 1 : 0, $result['uncertain']);
            self::assertSame($sending ? 0 : 1, $result['sent']);
            self::assertCount($sending ? 0 : 1, $f->email->sent);
        }
    }

    public function testEmailNetworkHandoffRunsOutsideTransactionAndDeletionDuringSendNeverRecreatesWork(): void
    {
        $f = new NotificationEmailFixture();
        $f->enable();
        $notice = $f->notice();
        $f->email->duringSend = function () use ($f, $notice): void {
            self::assertFalse($f->sis->sql->inTransaction());
            (new SqlAdmissionUpdatesRepository($f->sis->sql))->delete(
                $f->email->owner,
                new EntityId($notice['id']),
                1,
            );
        };
        self::assertSame(1, $f->worker()->run()['sent']);
        self::assertSame([], $f->sis->sql->rows('sis_notification_emails'));
    }

    public function testRequiredAuditAndFinalOwnerCheckRollBackConsentAndQueueCancellation(): void
    {
        foreach (['audit', 'owner', 'authority', 'stored'] as $failure) {
            $f = new NotificationEmailFixture();
            $f->enable();
            $f->notice();
            $before = array_map($f->sis->sql->rows(...), [
                'sis_notification_email_preferences', 'sis_notification_emails', 'sis_audit', 'sis_persons',
            ]);
            $audit = $f->email->audit(function () use ($f, $failure): void {
                match ($failure) {
                    'audit' => throw new \RuntimeException('Fictional audit failure.'),
                    'owner' => $f->sis->sql->update('sis_persons', ['owner_user_id' => $f->sis->user()->value],
                        ['id' => $f->email->person->value]),
                    'authority' => $f->sis->access->actor = EntityId::generate(),
                    'stored' => $f->sis->sql->update(
                        'sis_notification_email_preferences',
                        ['enabled' => 1],
                        ['id' => $f->email->person->value]
                    ),
                };
            });
            try {
                $f->service($audit)->save($f->email->person, 1, false);
                self::fail('Final fence failed to reject a changed decision.');
            } catch (\RuntimeException) {
                self::assertSame($before, array_map($f->sis->sql->rows(...), [
                    'sis_notification_email_preferences', 'sis_notification_emails', 'sis_audit', 'sis_persons',
                ]));
            }
        }
    }

    public function testDisabledAccountsOwnershipChangesAndMissingOrAcknowledgedSourcesPreventDelivery(): void
    {
        foreach (['disabled', 'owner', 'source', 'read', 'consent'] as $change) {
            $f = new NotificationEmailFixture();
            $f->enable();
            $notice = $f->notice();
            match ($change) {
                'disabled' => $f->email->changeUser(static fn ($u) => $u->changeSignIn(
                    false,
                    EntityId::generate(), hash('sha256', 'Fictional suspension.'),
                )),
                'owner' => $f->sis->sql->update('sis_persons', ['owner_user_id' => $f->sis->user()->value],
                    ['id' => $f->email->person->value]),
                'source' => $f->sis->sql->execute('DELETE FROM sis_admission_updates WHERE id = ?', [$notice['id']]),
                'read' => $f->sis->sql->update(
                    'sis_admission_updates',
                    ['read_revision' => 1], ['id' => $notice['id']],
                ),
                'consent' => $f->sis->sql->update(
                    'sis_notification_email_preferences',
                    ['version' => 2],
                    ['id' => $f->email->person->value]
                ),
            };
            self::assertSame(1, $f->worker()->run()['cancelled'], $change);
            self::assertSame([], $f->email->sent);
            self::assertSame([], $f->sis->sql->rows('sis_notification_emails'));
        }
    }

    public function testTransientPreflightFailureWaitsWithoutMailAndConsentRollbackLeavesNoOrphanWork(): void
    {
        $f = new NotificationEmailFixture();
        $f->enable();
        $verification = $this->createStub(\Domain\User\Service\VerifiedEmailRecipient::class);
        $verification->method('verifiedRecipient')->willThrowException(
            new \RuntimeException('Fictional storage failure.'),
        );
        try {
            $f->sis->transactions->run(function () use ($f): void {
                $f->notice();
                throw new \RuntimeException('Fictional transaction rollback.');
            });
        } catch (\RuntimeException) {
            self::assertSame([], $f->sis->sql->rows('sis_notification_emails'));
            self::assertSame([], $f->sis->sql->rows('sis_admission_updates'));
        }
        $f->notice();
        self::assertSame(1, $f->worker($f->service(verification: $verification))->run()['waiting']);
        self::assertSame('checking', $f->job()['state']);
        self::assertSame([], $f->email->sent);
        $f->sis->clock->time = $f->sis->clock->time->modify('+3 minutes');
        self::assertSame(1, $f->worker()->run()['sent']);
    }

    public function testPendingJobsArePagedAndStaffOrForeignOwnersCannotRetryOrCancel(): void
    {
        $f = new NotificationEmailFixture();
        $f->enable();
        $notice = $f->notice();
        $job = $f->job();
        for ($i = 0; $i < 21; $i++) {
            $f->sis->sql->insert('sis_notification_emails', array_replace($job, [
                'id' => EntityId::generate()->value, 'notice_id' => EntityId::generate()->value,
            ]));
        }
        $first = $f->service()->view($f->email->person);
        self::assertCount(20, $first['jobs']);
        self::assertNotNull($first['next']);
        $next = $f->service()->view($f->email->person, new EntityId($first['next']));
        self::assertCount(2, $next['jobs']);
        self::assertNull($next['next']);
        self::assertSame(['id', 'version', 'state'], array_keys($first['jobs'][0]));
        foreach ([false, true] as $staff) {
            $f->sis->access->actor = $f->sis->user();
            $f->sis->access->staff = $staff;
            try {
                $f->service()->manage($f->email->person, new EntityId($job['id']), 1, false, false);
                self::fail('Another account controlled email delivery.');
            } catch (AccessDeniedException) {
                self::assertCount(22, $f->sis->sql->rows('sis_notification_emails'));
            }
        }
    }
}
