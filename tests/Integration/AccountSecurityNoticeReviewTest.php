<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Communications\Service\MailTransport;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\AccountSecurityNoticeReview;
use Domain\User\Service\AccountSecurityNotices;
use Domain\User\Service\AccountSecurityNoticeWorker;
use Infrastructure\Persistence\Repository\SqlAccountSecurityNoticeRepository;
use PersonManagementFixture;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Tests\Support\SecurityNoticeMail;

/** Operators resend or dismiss notices whose delivery was uncertain; the worker never resends one on its own. */
final class AccountSecurityNoticeReviewTest extends TestCase
{
    private const string TABLE = 'sis_account_security_notices';
    private const string REVIEWS = 'sis_account_security_notice_reviews';

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/PersonManagementFixture.php';
        require_once dirname(__DIR__) . '/Support/SecurityNoticeMail.php';
        require_once dirname(__DIR__, 2) . '/database/migrations/20261227000001_AddSisAccountSecurityNoticeReview.php';
    }

    public function testAnUncertainNoticeIsKeptWithItsReasonAndTimeAndListedWithoutItsMessage(): void
    {
        [$f, $mail, $notice] = $this->uncertain();
        $row = $f->sis->sql->one(self::TABLE, ['id' => $notice]);
        self::assertSame(['uncertain', 'handoff_failed', 0], [$row['state'], $row['uncertain_reason'],
            (int) $row['resends']]);
        self::assertSame($f->sis->clock->now()->getTimestamp(), (int) $row['uncertain_at']);
        // Never sent again by the worker on its own.
        $this->worker($f, $mail)->run();
        self::assertSame(1, $mail->attempts);

        $page = $this->review($f)->page();
        self::assertCount(1, $page['notices']);
        $item = $page['notices'][0];
        self::assertSame([$notice, AccountSecurityNotices::PASSWORD, 'handoff_failed', 0, 3, true, 'current'], [
            $item['id'], $item['kind'], $item['reason'], $item['resends'], $item['resends_left'], $item['readable'],
            $item['address'],
        ]);
        $person = $f->sis->sql->one('sis_persons', ['owner_user_id' => $row['user_id']]);
        self::assertSame($person['given_name'] . ' ' . $person['family_name'], $item['owner']);
        self::assertMatchesRegularExpression('/\A.…@/u', (string) $item['recipient']);
        self::assertSame([3, 30, null], [$page['max_resends'], $page['retention_days'], $page['next']]);
        $json = json_encode($page, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $email = $f->accounts->view($this->personFor($f, $notice))['email'];
        foreach ([$email, 'password was changed', 'portal', 'sealed', 'attempt'] as $private) {
            self::assertStringNotContainsStringIgnoringCase($private, $json);
        }
        // Listing is a read: it records nothing.
        self::assertSame([], $f->sis->audit->forSubject(new EntityId($notice)));
    }

    public function testAReviewedResendQueuesTheSameNoticeOnceAndARetryReturnsTheOriginalResult(): void
    {
        [$f, $mail, $notice] = $this->uncertain();
        $service = $this->review($f);
        $id = new EntityId($notice);
        $reason = 'Fictional: the owner says no message arrived.';
        $reviewed = $service->review($id, $this->version($f, $notice), 'resend', $reason);
        $version = $reviewed['notice']['version'];
        // Reviewing changes nothing.
        self::assertSame('uncertain', $f->sis->sql->one(self::TABLE, ['id' => $notice])['state']);
        $operation = new EntityId($reviewed['operation_id']);
        $service->confirm($id, $version, 'resend', $reason, $operation, $reviewed['review_token']);
        $service->confirm($id, $version, 'resend', $reason, $operation, $reviewed['review_token']);
        $row = $f->sis->sql->one(self::TABLE, ['id' => $notice]);
        self::assertSame(['queued', 1, $version + 1], [$row['state'], (int) $row['resends'], (int) $row['version']]);
        self::assertCount(1, $f->sis->sql->rows(self::REVIEWS));
        $receipt = $f->sis->sql->rows(self::REVIEWS)[0];
        self::assertStringNotContainsString('Fictional: the owner', json_encode($receipt, JSON_THROW_ON_ERROR));
        self::assertSame(
            ['action' => 'resend', 'resend_number' => 1],
            array_intersect_key(
                $service->resolved($id, $version, 'resend', $reason, $operation),
                ['action' => true, 'resend_number' => true],
            ),
        );
        $actions = array_column($f->sis->audit->forSubject($id), 'action');
        self::assertSame(1, count(array_keys($actions, 'security_notice.resent', true)));
        self::assertContains('security_notice.reviewed', $actions);

        // The worker sends it to the address it was written for, with a new handoff attempt.
        $mail->fail = false;
        self::assertSame(1, $this->worker($f, $mail)->run()['sent']);
        self::assertSame(
            $f->accounts->view($this->personFor($f, $notice, $receipt['user_id']))['email'],
            $mail->sent[0]['recipient']
        );
        self::assertNotSame($row['attempt_id'], '');
        self::assertSame([], $f->sis->sql->rows(self::TABLE));
        // A retry after delivery still returns the original decision without a second write.
        $service->confirm($id, $version, 'resend', $reason, $operation, $reviewed['review_token']);
        self::assertCount(1, $f->sis->sql->rows(self::REVIEWS));
        // The same reference cannot be reused for a different decision.
        $this->expectException(ConcurrentModificationException::class);
        $service->confirm($id, $version, 'dismiss', $reason, $operation, $reviewed['review_token']);
    }

    public function testResendsAreCappedAtThreeThenOnlyADismissalWithAReasonIsFinal(): void
    {
        [$f, $mail, $notice] = $this->uncertain();
        $service = $this->review($f);
        $id = new EntityId($notice);
        for ($round = 1; $round <= 3; $round++) {
            $this->decide($service, $id, $this->version($f, $notice), 'resend', 'Fictional resend ' . $round);
            // Uncertain again: back on the list with the attempt count.
            $this->worker($f, $mail)->run();
            $row = $f->sis->sql->one(self::TABLE, ['id' => $notice]);
            self::assertSame(['uncertain', $round], [$row['state'], (int) $row['resends']]);
        }
        self::assertSame(4, $mail->attempts);
        self::assertSame(0, $service->page()['notices'][0]['resends_left']);
        try {
            $service->review($id, $this->version($f, $notice), 'resend', 'Fictional fourth resend');
            self::fail('A fourth resend was accepted.');
        } catch (ValidationException) {
        }
        try {
            $service->review($id, $this->version($f, $notice), 'dismiss', "  \n ");
            self::fail('A dismissal without a reason was accepted.');
        } catch (ValidationException) {
        }
        $this->decide($service, $id, $this->version($f, $notice), 'dismiss', 'Fictional: owner confirmed by phone.');
        self::assertSame([], $f->sis->sql->rows(self::TABLE));
        self::assertSame([], $service->page()['notices']);
        self::assertSame(4, count($f->sis->sql->rows(self::REVIEWS)));
        self::assertContains('security_notice.dismissed', array_column($f->sis->audit->forSubject($id), 'action'));
        $mail->fail = false;
        $this->worker($f, $mail)->run();
        self::assertSame(4, $mail->attempts);
        $this->expectException(RecordNotFoundException::class);
        $service->review($id, 1, 'dismiss', 'Fictional again');
    }

    public function testAChangedNoticeOrAnotherOperatorsProofIsRefused(): void
    {
        [$f, , $notice] = $this->uncertain();
        $service = $this->review($f);
        $id = new EntityId($notice);
        $version = $this->version($f, $notice);
        $first = $service->review($id, $version, 'dismiss', 'Fictional first review');
        $second = $service->review($id, $version, 'resend', 'Fictional second review');
        $this->decide($service, $id, $version, 'resend', 'Fictional second review', $second);
        try {
            $service->confirm(
                $id,
                $version,
                'dismiss',
                'Fictional first review',
                new EntityId($first['operation_id']),
                $first['review_token']
            );
            self::fail('A stale review was accepted.');
        } catch (ConcurrentModificationException) {
        }
        self::assertSame('queued', $f->sis->sql->one(self::TABLE, ['id' => $notice])['state']);
        try {
            $service->review($id, $version, 'dismiss', 'Fictional stale version');
            self::fail('A stale version was reviewed.');
        } catch (ConcurrentModificationException) {
        }

        // A tampered proof or one for another reason is refused.
        [$g, , $other] = $this->uncertain();
        $otherService = $this->review($g);
        $otherId = new EntityId($other);
        $v = $this->version($g, $other);
        try {
            $otherService->review($otherId, $v + 1, 'dismiss', 'Fictional unseen version');
            self::fail('A version the operator never saw was reviewed.');
        } catch (ConcurrentModificationException) {
        }
        $reviewed = $otherService->review($otherId, $v, 'dismiss', 'Fictional reviewed reason');
        try {
            $otherService->confirm(
                $otherId,
                $v,
                'dismiss',
                'Fictional different reason',
                new EntityId($reviewed['operation_id']),
                $reviewed['review_token']
            );
            self::fail('A changed reason was accepted.');
        } catch (ValidationException) {
        }
        // Another operator cannot use the proof.
        $g->sis->access->actor = $g->sis->user();
        try {
            $otherService->confirm(
                $otherId,
                $v,
                'dismiss',
                'Fictional reviewed reason',
                new EntityId($reviewed['operation_id']),
                $reviewed['review_token']
            );
            self::fail('Another operator used the proof.');
        } catch (AccessDeniedException) {
        }
        self::assertSame('uncertain', $g->sis->sql->one(self::TABLE, ['id' => $other])['state']);
    }

    public function testOnlyTheReviewDutyWithWorkspaceEntryCanListReviewOrConfirm(): void
    {
        [$f, , $notice] = $this->uncertain();
        $service = $this->review($f);
        $id = new EntityId($notice);
        $version = $this->version($f, $notice);
        $reviewed = $service->review($id, $version, 'dismiss', 'Fictional reason');
        $access = $f->sis->access;
        $access->staff = false;
        foreach ([[], ['admin:dashboard'], [AccountSecurityNoticeReview::PERMISSION]] as $grants) {
            $access->grants = $grants;
            foreach (
                [
                fn () => $service->page(),
                fn () => $service->review($id, $version, 'dismiss', 'Fictional reason'),
                fn () => $service->confirm(
                    $id,
                    $version,
                    'dismiss',
                    'Fictional reason',
                    new EntityId($reviewed['operation_id']),
                    $reviewed['review_token']
                ),
                ] as $call
            ) {
                try {
                    $call();
                    self::fail('Uncertain notices were reachable without both duties.');
                } catch (AccessDeniedException) {
                }
            }
        }
        $access->grants = ['admin:dashboard', AccountSecurityNoticeReview::PERMISSION];
        self::assertCount(1, $service->page()['notices']);
        self::assertSame('uncertain', $f->sis->sql->one(self::TABLE, ['id' => $notice])['state']);
    }

    public function testTheThirtyDayDiscardStillAppliesAndReceiptsAreDiscardedAfterAYear(): void
    {
        [$f, $mail, $notice] = $this->uncertain();
        $service = $this->review($f);
        $this->decide($service, new EntityId($notice), $this->version($f, $notice), 'resend', 'Fictional resend');
        $this->worker($f, $mail)->run();
        $f->sis->clock->time = $f->sis->clock->time->modify('+31 days');
        self::assertSame(1, $this->worker($f, $mail)->run()['expired']);
        self::assertSame([], $f->sis->sql->rows(self::TABLE));
        self::assertCount(1, $f->sis->sql->rows(self::REVIEWS));
        $f->sis->clock->time = $f->sis->clock->time->modify('+335 days');
        self::assertSame(1, $this->worker($f, $mail)->run()['expired']);
        self::assertSame([], $f->sis->sql->rows(self::REVIEWS));
    }

    public function testAnUnreadableNoticeCanOnlyBeDismissedAndPagesFollowTheStagedOrder(): void
    {
        [$f, $mail, $notice] = $this->uncertain();
        $f->sis->sql->update(self::TABLE, ['sealed_notice' => 'fictional-tampered'], ['id' => $notice]);
        $service = $this->review($f);
        $item = $service->page()['notices'][0];
        self::assertSame([false, null, 'unknown'], [$item['readable'], $item['recipient'], $item['address']]);
        try {
            $service->review(new EntityId($notice), $this->version($f, $notice), 'resend', 'Fictional');
            self::fail('An unreadable notice was offered for resending.');
        } catch (ValidationException) {
        }
        // Twenty-six more uncertain notices: two pages, oldest staged first.
        $staged = $f->sis->sql->one(self::TABLE, ['id' => $notice]);
        for ($i = 0; $i < 26; $i++) {
            $f->sis->sql->insert(self::TABLE, ['id' => EntityId::generate()->value, 'change_ref' => 'v' . (100 + $i),
                'created_at' => (int) $staged['created_at'] + 1 + $i] + array_diff_key($staged, ['id' => 1,
                'change_ref' => 1, 'created_at' => 1]));
        }
        $first = $service->page();
        self::assertCount(25, $first['notices']);
        self::assertSame($notice, $first['notices'][0]['id']);
        $second = $service->page($first['next']);
        self::assertCount(2, $second['notices']);
        self::assertNull($second['next']);
        $ids = static fn (array $page): array => array_column($page['notices'], 'id');
        self::assertSame([], array_intersect($ids($first), $ids($second)));
        $this->expectException(ValidationException::class);
        $service->page('not-a-position');
    }

    public function testTheMigrationAddsTheDutyToTheSystemAdministratorRoleOnceAndRefusesRollback(): void
    {
        $f = new PersonManagementFixture();
        $s = $f->sis;
        $r = new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql);
        $admin = $r->roleNamed('admin')->id;
        $permission = new EntityId(
            $s->sql->one('sis_access_permissions', ['name' => AccountSecurityNoticeReview::PERMISSION])['id']
        );
        $pair = ['role_id' => $admin->value, 'permission_id' => $permission->value];
        self::assertCount(1, $s->sql->rows('sis_access_role_permissions', $pair));
        $r->assign(\Domain\Access\Enum\GrantKind::RolePermission, $admin, $permission, false);
        $migration = new \AddSisAccountSecurityNoticeReview('20261227000001');
        $migration->setObjectMap(new \ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($s->connection, 'migration'),
        ]));
        $migration->up();
        $migration->up();
        self::assertCount(1, $s->sql->rows('sis_access_role_permissions', $pair));
        $expected = ['admin' => true, 'super' => true, 'staff' => false, 'manager' => false, 'faculty' => false,
            'parent' => false, 'student' => false, 'user' => false];
        foreach ($expected as $role => $allowed) {
            $user = $s->user();
            $r->assign(\Domain\Access\Enum\GrantKind::UserRole, $user, $r->roleNamed($role)->id, true);
            self::assertSame($allowed, $r->allows($user->value, AccountSecurityNoticeReview::PERMISSION), $role);
        }
        $this->expectException(\LogicException::class);
        $migration->down();
    }

    public function testRealRoutesAreCsrfProtectedPrivateIdempotentAndNeedBothDuties(): void
    {
        $process = new \Symfony\Component\Process\Process([PHP_BINARY, '-d', 'memory_limit=128M',
            dirname(__DIR__) . '/Support/ConsoleStatusSmoke.php', 'check-security-notice-review']);
        $process->setTimeout(20);
        $process->run();
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput() . $process->getOutput());
    }

    /** @return array{PersonManagementFixture, SecurityNoticeMail, string} */
    private function uncertain(): array
    {
        $f = new PersonManagementFixture();
        $person = $f->person();
        $f->sis->securityMail = true;
        $f->accounts->password(
            $person->id,
            'fictional-replacement-password-for-tests',
            $f->accounts->view($person->id)['version'],
        );
        $mail = new SecurityNoticeMail();
        $mail->fail = true;
        self::assertSame(1, $this->worker($f, $mail)->run()['uncertain']);
        $rows = $f->sis->sql->rows(self::TABLE);
        self::assertCount(1, $rows);
        return [$f, $mail, (string) $rows[0]['id']];
    }

    private function version(PersonManagementFixture $f, string $notice): int
    {
        return (int) $f->sis->sql->one(self::TABLE, ['id' => $notice])['version'];
    }

    private function personFor(PersonManagementFixture $f, string $notice, ?string $user = null): EntityId
    {
        $user ??= (string) $f->sis->sql->one(self::TABLE, ['id' => $notice])['user_id'];
        return new EntityId((string) $f->sis->sql->one('sis_persons', ['owner_user_id' => $user])['id']);
    }

    /** @param array<string,mixed>|null $reviewed */
    private function decide(
        AccountSecurityNoticeReview $service,
        EntityId $id,
        int $version,
        string $action,
        string $reason,
        ?array $reviewed = null,
    ): void {
        $reviewed ??= $service->review($id, $version, $action, $reason);
        $service->confirm(
            $id,
            $version,
            $action,
            $reason,
            new EntityId($reviewed['operation_id']),
            $reviewed['review_token']
        );
    }

    private function review(PersonManagementFixture $f): AccountSecurityNoticeReview
    {
        $s = $f->sis;
        return new AccountSecurityNoticeReview(
            new SqlAccountSecurityNoticeRepository($s->sql),
            $s->accountSecurityNotices(),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            $s->dropCipher,
        );
    }

    private function worker(PersonManagementFixture $f, MailTransport $mail): AccountSecurityNoticeWorker
    {
        return new AccountSecurityNoticeWorker(
            new SqlAccountSecurityNoticeRepository($f->sis->sql),
            $f->sis->accountSecurityNotices(),
            $mail,
            $f->sis->transactions,
            $f->sis->clock,
            $f->sis->securityMailPolicy(),
        );
    }
}
