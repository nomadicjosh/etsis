<?php

declare(strict_types=1);

namespace Tests\Integration;

use CampusFixture;
use Domain\Communications\Service\MailTransport;
use Domain\Person\Service\PersonProfileAccess;
use Domain\Person\Service\ProfileUpdateRequestService;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\AccountSecurityNotices;
use Domain\User\Service\AccountSecurityNoticeWorker;
use Infrastructure\Identity\RandomInstitutionalIdGenerator;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlAccountSecurityNoticeRepository;
use Infrastructure\Persistence\Repository\SqlPersonAccountRepository;
use Infrastructure\Persistence\Repository\SqlPersonProfileRepository;
use Infrastructure\Persistence\Repository\SqlProfileUpdateRequestRepository;
use PersonManagementFixture;
use Tests\Support\SecurityNoticeMail;
use PHPUnit\Framework\TestCase;

/** Transactional notices for sign-in email and password changes: staged with the change, sent at most once. */
final class AccountSecurityNoticeTest extends TestCase
{
    private const string TABLE = 'sis_account_security_notices';

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
        require_once dirname(__DIR__) . '/Support/PersonManagementFixture.php';
        require_once dirname(__DIR__) . '/Support/SecurityNoticeMail.php';
    }

    public function testAnOwnerEmailRequestTellsTheCurrentAddressOnceWithOnlyAMaskedNewAddress(): void
    {
        $c = new CampusFixture();
        $s = $c->sis;
        $person = $s->registrationService()->staff(
            EntityId::generate(),
            'Fictional',
            'Mover',
            'mover-old@example.invalid',
        );
        $s->securityMail = true;
        $s->access->actor = $person->ownerUserId;
        $s->access->staff = false;
        $s->access->grants = [];
        $service = $this->requests($c);
        $id = EntityId::generate();
        $message = 'Fictional: please move my sign-in.';
        $service->ask(null, $id, 'email', $message, 'mover.new@example.invalid');
        $service->ask(null, $id, 'email', $message, 'mover.new@example.invalid');
        $rows = $s->sql->rows(self::TABLE);
        self::assertCount(1, $rows);
        self::assertSame([AccountSecurityNotices::REQUESTED, 'r' . $id->value, 'queued'], [$rows[0]['kind'],
            $rows[0]['change_ref'], $rows[0]['state']]);
        $this->assertSealed($s);

        $mail = new SecurityNoticeMail();
        self::assertSame(1, $this->worker($s, $mail)->run()['sent']);
        self::assertCount(1, $mail->sent);
        self::assertSame('mover-old@example.invalid', $mail->sent[0]['recipient']);
        self::assertStringContainsString('m…@example.invalid', $mail->sent[0]['body']);
        self::assertStringNotContainsString('mover.new', $mail->sent[0]['body'] . $mail->sent[0]['subject']);
        self::assertStringNotContainsString($id->value, $mail->sent[0]['body']);
        self::assertStringEndsWith('https://campus.example.invalid/portal/', $mail->sent[0]['body']);
        self::assertSame([], $s->sql->rows(self::TABLE));
        self::assertSame(0, $this->worker($s, $mail)->run()['examined']);
        self::assertCount(1, $mail->sent);
    }

    public function testAStaffEmailChangeTellsTheOldAndNewAddressesAndAPasswordChangeTellsTheAccount(): void
    {
        $f = new PersonManagementFixture();
        $person = $f->person();
        $old = $f->accounts->view($person->id)['email'];
        $f->sis->securityMail = true;
        $f->accounts->email($person->id, 'renamed@example.invalid', $f->accounts->view($person->id)['version']);
        $kinds = array_column($f->sis->sql->rows(self::TABLE), 'kind');
        sort($kinds);
        self::assertSame([AccountSecurityNotices::EMAIL_NEW, AccountSecurityNotices::EMAIL_OLD], $kinds);
        $this->assertSealed($f->sis, [$old, 'renamed@example.invalid']);

        $mail = new SecurityNoticeMail();
        self::assertSame(2, $this->worker($f->sis, $mail)->run()['sent']);
        $byRecipient = array_column($mail->sent, null, 'recipient');
        self::assertEqualsCanonicalizing([$old, 'renamed@example.invalid'], array_keys($byRecipient));
        self::assertStringContainsString('r…@example.invalid', $byRecipient[$old]['body']);
        self::assertStringNotContainsString('renamed@', $byRecipient[$old]['body']);
        self::assertStringNotContainsString($old, $byRecipient['renamed@example.invalid']['body']);

        $f->accounts->password(
            $person->id,
            'fictional-replacement-password-for-tests',
            $f->accounts->view($person->id)['version'],
        );
        $rows = $f->sis->sql->rows(self::TABLE);
        self::assertSame([AccountSecurityNotices::PASSWORD], array_column($rows, 'kind'));
        $this->worker($f->sis, $mail)->run();
        self::assertSame('renamed@example.invalid', $mail->sent[2]['recipient']);
        self::assertStringNotContainsString('fictional-replacement-password', json_encode($mail->sent));
    }

    public function testRefusedChangesDisabledMailEarlierChangesAndFirstPasswordSetupStageNothing(): void
    {
        $f = new PersonManagementFixture();
        $first = $f->person();
        $second = $f->person();
        $version = $f->accounts->view($first->id)['version'];
        // Earlier changes made while mail was off are never reported afterwards.
        $f->accounts->email($first->id, 'quiet@example.invalid', $version);
        $f->sis->securityMail = true;
        self::assertSame([], $f->sis->sql->rows(self::TABLE));
        foreach (
            [
                fn () => $f->accounts->email($first->id, $f->accounts->view($second->id)['email'], $version + 1),
                fn () => $f->accounts->email($first->id, 'stale@example.invalid', $version),
                fn () => $f->accounts->password($first->id, 'short', $version + 1),
            ] as $refused
        ) {
            try {
                $refused();
                self::fail('A refused account change was accepted.');
            } catch (ValidationException | ConcurrentModificationException) {
            }
        }
        self::assertSame([], $f->sis->sql->rows(self::TABLE));

        // Completing a staff-issued first-password setup sets a password; it does not change one.
        $f->sis->sql->insert('sis_account_setup', [
            'id' => EntityId::generate()->value,
            'person_id' => $second->id->value,
            'user_id' => $second->ownerUserId->value,
            'token_hash' => hash('sha256', 'fictional-setup'),
            'credential_hash' => hash('sha256', 'fictional-credential'),
            'expires_at' => '2026-08-12T10:00:00.000000Z',
            'requested_at' => '2026-08-10T10:00:00.000000Z',
            'consumed_at' => null,
            'state' => 'sent',
            'encrypted_notice' => null,
            'sealed_grant' => 'fictional',
        ]);
        $f->accounts->password(
            $second->id,
            'fictional-first-password-for-a-setup',
            $f->accounts->view($second->id)['version'],
        );
        self::assertSame([], $f->sis->sql->rows(self::TABLE));
    }

    public function testDeliveryFailuresNeverUndoTheChangeOrSendTheSameNoticeTwice(): void
    {
        $f = new PersonManagementFixture();
        $person = $f->person();
        $f->sis->securityMail = true;
        $f->accounts->password(
            $person->id,
            'fictional-replacement-password-for-tests',
            $f->accounts->view($person->id)['version'],
        );
        $version = $f->accounts->view($person->id)['version'];

        // Mail not ready: nothing is claimed and the notice waits unchanged.
        $mail = new SecurityNoticeMail();
        $mail->ready = false;
        try {
            $this->worker($f->sis, $mail)->run();
            self::fail('An unready transport was used.');
        } catch (\DomainException) {
        }
        self::assertSame('queued', $f->sis->sql->rows(self::TABLE)[0]['state']);

        // The handoff began but was not confirmed: keep it as uncertain and never hand it off again.
        $mail->ready = true;
        $mail->fail = true;
        self::assertSame(1, $this->worker($f->sis, $mail)->run()['uncertain']);
        $mail->fail = false;
        $again = $this->worker($f->sis, $mail)->run();
        self::assertSame([0, 0], [$again['examined'], $again['sent']]);
        self::assertSame([1, 0], [$mail->attempts, count($mail->sent)]);
        self::assertSame('uncertain', $f->sis->sql->rows(self::TABLE)[0]['state']);
        self::assertSame($version, $f->accounts->view($person->id)['version']);

        // A worker that stopped mid-send leaves a lapsed sending lease: that also becomes uncertain, never resent.
        $f->accounts->password(
            $person->id,
            'fictional-second-password-for-the-tests',
            $f->accounts->view($person->id)['version'],
        );
        $pending = array_values(array_filter(
            $f->sis->sql->rows(self::TABLE),
            fn (array $row): bool => $row['state'] === 'queued',
        ))[0];
        $f->sis->sql->update(self::TABLE, ['state' => 'sending', 'lease_until' => 1], ['id' => $pending['id']]);
        $this->worker($f->sis, $mail)->run();
        self::assertSame([1, 0], [$mail->attempts, count($mail->sent)]);

        // Undeliverable notices are discarded after thirty days.
        $f->sis->clock->time = $f->sis->clock->time->modify('+31 days');
        self::assertSame(2, $this->worker($f->sis, $mail)->run()['expired']);
        self::assertSame([], $f->sis->sql->rows(self::TABLE));
    }

    public function testATamperedRowIsDiscardedUnsentAndTheMaskRevealsOnlyTheFirstCharacterAndDomain(): void
    {
        $f = new PersonManagementFixture();
        $first = $f->person();
        $second = $f->person();
        $f->sis->securityMail = true;
        foreach ([$first, $second] as $person) {
            $f->accounts->password(
                $person->id,
                'fictional-replacement-password-for-tests',
                $f->accounts->view($person->id)['version'],
            );
        }
        $rows = array_column($f->sis->sql->rows(self::TABLE), null, 'user_id');
        // Copying another account's sealed binding onto a row must not redirect its notice.
        $f->sis->sql->update(
            self::TABLE,
            ['sealed_notice' => $rows[$second->ownerUserId->value]['sealed_notice']],
            ['id' => $rows[$first->ownerUserId->value]['id']],
        );
        $mail = new SecurityNoticeMail();
        $result = $this->worker($f->sis, $mail)->run();
        self::assertSame([1, 1], [$result['sent'], $result['discarded']]);
        self::assertSame($f->accounts->view($second->id)['email'], $mail->sent[0]['recipient']);
        self::assertSame('a…@campus.example.invalid', AccountSecurityNotices::mask('ann@campus.example.invalid'));
        self::assertSame('…', AccountSecurityNotices::mask('not-an-address'));
    }

    /** @param list<string> $addresses */
    private function assertSealed(\SisFixture $s, array $addresses = []): void
    {
        $raw = json_encode($s->sql->rows(self::TABLE));
        foreach (['@example.invalid', 'portal', 'nothing has changed', ...$addresses] as $plain) {
            self::assertStringNotContainsStringIgnoringCase($plain, $raw);
        }
    }

    private function worker(\SisFixture $s, MailTransport $mail): AccountSecurityNoticeWorker
    {
        return new AccountSecurityNoticeWorker(
            new SqlAccountSecurityNoticeRepository($s->sql),
            $s->accountSecurityNotices(),
            $mail,
            $s->transactions,
            $s->clock,
            $s->securityMailPolicy(),
        );
    }

    private function requests(CampusFixture $c): ProfileUpdateRequestService
    {
        $s = $c->sis;
        return new ProfileUpdateRequestService(
            new SqlProfileUpdateRequestRepository($s->sql, $c->cipher),
            new PersonProfileAccess(
                new SqlPersonAccountRepository($s->sql, $s->admissions, new RandomInstitutionalIdGenerator()),
                $s->admissions,
                new SqlAccessRepository($s->sql),
                $s->access,
            ),
            new SqlPersonProfileRepository($s->sql),
            $s->profileLedger(),
            $s->transactions,
            $s->audit,
            $s->clock,
            $s->accountSecurityNotices(),
        );
    }
}
