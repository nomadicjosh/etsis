<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Communications\Service\MailTransport;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\AccountSecurityNotices;
use Domain\User\Service\AccountSecurityNoticeWorker;
use Domain\User\Service\SignInBrowsers;
use Infrastructure\Persistence\Repository\SqlAccountSecurityNoticeRepository;
use Infrastructure\Persistence\Repository\SqlSignInBrowserRepository;
use PersonManagementFixture;
use PHPUnit\Framework\TestCase;
use Tests\Support\SecurityNoticeMail;

/** Notices for sign-ins from new browsers and for staff changes to how an owner signs in. */
final class SignInBrowserNoticeTest extends TestCase
{
    private const string NOTICES = 'sis_account_security_notices';
    private const string BROWSERS = 'sis_sign_in_browsers';
    private const string FIREFOX = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:128.0) Gecko/20100101 Firefox/128.0';
    private const string KEY = 'fictional-application-key-for-browser-tests-only';

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/PersonManagementFixture.php';
        require_once dirname(__DIR__) . '/Support/SecurityNoticeMail.php';
        require_once dirname(__DIR__) . '/Support/InstitutionalBindingFixture.php';
    }

    public function testANewBrowserIsReportedOnceAndTheFirstEverSignInIsLearnedQuietly(): void
    {
        $f = new PersonManagementFixture();
        $f->sis->securityMail = true;
        $f->sis->clock->time = new \DateTimeImmutable(
            '2026-08-10 10:00:00',
            new \DateTimeZone('America/Los_Angeles'),
        );
        $person = $f->person();
        $user = $person->ownerUserId;
        $browsers = $this->browsers($f->sis);
        $first = $this->token('a');
        $second = $this->token('b');

        $browsers->recognize($user, $first, self::FIREFOX);
        $browsers->recognize($user, $first, self::FIREFOX);
        self::assertSame([], $f->sis->sql->rows(self::NOTICES));

        $browsers->recognize($user, $second, self::FIREFOX);
        $browsers->recognize($user, $second, self::FIREFOX);
        $rows = $f->sis->sql->rows(self::NOTICES);
        self::assertSame([AccountSecurityNotices::NEW_BROWSER], array_column($rows, 'kind'));

        // Only keyed hashes and times are stored: no token, user agent, address or browser name.
        $stored = $f->sis->sql->rows(self::BROWSERS);
        self::assertCount(2, $stored);
        self::assertEqualsCanonicalizing(
            ['id', 'user_id', 'browser_hash', 'first_seen_at', 'last_seen_at'],
            array_keys($stored[0]),
        );
        $raw = json_encode([$stored, $rows]);
        foreach ([$first, $second, 'Firefox', 'Windows', '127.0.0.1', '@example.invalid'] as $plain) {
            self::assertStringNotContainsStringIgnoringCase($plain, $raw);
        }

        $mail = new SecurityNoticeMail();
        self::assertSame(1, $this->worker($f->sis, $mail)->run()['sent']);
        $message = $mail->sent[0];
        self::assertSame($f->accounts->view($person->id)['email'], $message['recipient']);
        self::assertStringContainsString('Firefox on Windows', $message['body']);
        self::assertStringContainsString('Aug 10, 2026 at 10:00 am Pacific Daylight Time', $message['body']);
        self::assertStringContainsString('If this was you, no action is needed.', $message['body']);
        self::assertStringContainsString('change your password', $message['body']);
        self::assertStringEndsWith('https://campus.example.invalid/portal/', $message['body']);
        self::assertStringNotContainsString($second, json_encode($mail->sent));
    }

    public function testABrowserUnusedFor180DaysIsForgottenAndReportedAgain(): void
    {
        $f = new PersonManagementFixture();
        $f->sis->securityMail = true;
        $user = $f->person()->ownerUserId;
        $browsers = $this->browsers($f->sis);
        $browsers->recognize($user, $this->token('a'));
        $f->sis->clock->time = $f->sis->clock->time->modify('+179 days');
        $browsers->recognize($user, $this->token('a'));
        self::assertSame([], $f->sis->sql->rows(self::NOTICES));
        $f->sis->clock->time = $f->sis->clock->time->modify('+181 days');
        $browsers->recognize($user, $this->token('a'));
        self::assertCount(1, $f->sis->sql->rows(self::NOTICES));
        self::assertCount(1, $f->sis->sql->rows(self::BROWSERS));

        // The worker also forgets unused browsers of accounts that never sign in again.
        $f->sis->clock->time = $f->sis->clock->time->modify('+181 days');
        $this->worker($f->sis, new SecurityNoticeMail())->run();
        self::assertSame([], $f->sis->sql->rows(self::BROWSERS));
    }

    public function testAtMostTwentyBrowsersAreRememberedAndTheLeastRecentlyUsedIsForgotten(): void
    {
        $f = new PersonManagementFixture();
        $f->sis->securityMail = true;
        $user = $f->person()->ownerUserId;
        $browsers = $this->browsers($f->sis);
        $browsers->recognize($user, $this->token('a'));
        for ($i = 1; $i <= SignInBrowsers::KEEP; $i++) {
            $f->sis->clock->time = $f->sis->clock->time->modify('+1 minute');
            $browsers->recognize($user, $this->token(sprintf('%02x', $i)));
        }
        self::assertCount(SignInBrowsers::KEEP, $f->sis->sql->rows(self::BROWSERS));
        self::assertCount(SignInBrowsers::KEEP, $f->sis->sql->rows(self::NOTICES));
        $f->sis->clock->time = $f->sis->clock->time->modify('+1 minute');
        $browsers->recognize($user, $this->token('a'));
        self::assertCount(SignInBrowsers::KEEP + 1, $f->sis->sql->rows(self::NOTICES));
        self::assertCount(SignInBrowsers::KEEP, $f->sis->sql->rows(self::BROWSERS));
    }

    public function testABrowserTokenCopiedToAnotherAccountIsNewThere(): void
    {
        $f = new PersonManagementFixture();
        $f->sis->securityMail = true;
        $one = $f->person()->ownerUserId;
        $two = $f->person()->ownerUserId;
        $browsers = $this->browsers($f->sis);
        $shared = $this->token('c');
        $browsers->recognize($one, $shared);
        $browsers->recognize($two, $this->token('d'));
        $browsers->recognize($two, $shared);
        $rows = $f->sis->sql->rows(self::NOTICES);
        self::assertCount(1, $rows);
        self::assertSame($two->value, $rows[0]['user_id']);
        $hashes = array_column($f->sis->sql->rows(self::BROWSERS), 'browser_hash');
        self::assertCount(3, array_unique($hashes));
    }

    public function testStaffSignInChangesAreReportedWithTheChangeAndNotAfterARollback(): void
    {
        $f = new PersonManagementFixture();
        $person = $f->person();
        $f->sis->securityMail = true;
        $version = fn (): int => $f->accounts->view($person->id)['version'];

        try {
            $f->sis->transactions->run(function () use ($f, $person, $version): void {
                $f->accounts->signIn($person->id, false, $version(), EntityId::generate(), 'Fictional review');
                throw new \RuntimeException('Fictional failure after the change.');
            });
            self::fail('The failing transaction committed.');
        } catch (\RuntimeException) {
        }
        self::assertSame([], $f->sis->sql->rows(self::NOTICES));

        $f->accounts->signIn($person->id, false, $version(), EntityId::generate(), 'Fictional review');
        $f->accounts->signIn($person->id, true, $version(), EntityId::generate(), 'Fictional restoration');
        $f->accounts->password($person->id, 'fictional-staff-reset-password-for-tests', $version());
        $kinds = array_column($f->sis->sql->rows(self::NOTICES), 'kind');
        self::assertEqualsCanonicalizing([
            AccountSecurityNotices::SIGN_IN_OFF,
            AccountSecurityNotices::SIGN_IN_ON,
            AccountSecurityNotices::PASSWORD,
        ], $kinds);
        $raw = json_encode($f->sis->sql->rows(self::NOTICES));
        self::assertStringNotContainsString('Fictional review', $raw);
        self::assertStringNotContainsString('@example.invalid', $raw);

        $mail = new SecurityNoticeMail();
        self::assertSame(3, $this->worker($f->sis, $mail)->run()['sent']);
        $subjects = array_column($mail->sent, 'subject');
        self::assertContains('Sign-in to your campus account was turned off', $subjects);
        self::assertContains('Sign-in to your campus account was turned back on', $subjects);
        self::assertStringNotContainsString('Fictional review', json_encode($mail->sent));
    }

    public function testTheInstitutionSwitchesTurnTheOptionalNoticesOff(): void
    {
        $f = new PersonManagementFixture();
        $person = $f->person();
        $f->sis->securityMail = true;
        $f->sis->sql->update('sis_institution_profile', ['notify_new_browser' => 0, 'notify_sign_in_access' => 0], [
            'id' => '00000000000000000000000001',
        ]);
        $browsers = $this->browsers($f->sis);
        $browsers->recognize($person->ownerUserId, $this->token('a'));
        $browsers->recognize($person->ownerUserId, $this->token('b'));
        $version = fn (): int => $f->accounts->view($person->id)['version'];
        $f->accounts->signIn($person->id, false, $version(), EntityId::generate(), 'Fictional review');
        self::assertSame([], $f->sis->sql->rows(self::NOTICES));
        // Changes to the sign-in email and password are always reported.
        $f->accounts->password($person->id, 'fictional-staff-reset-password-for-tests', $version());
        self::assertSame(
            [AccountSecurityNotices::PASSWORD],
            array_column($f->sis->sql->rows(self::NOTICES), 'kind'),
        );
    }

    public function testAddingAnInstitutionalSignInLinkIsReportedWithTheDecision(): void
    {
        $b = new \Tests\Support\InstitutionalBindingFixture();
        $p = $b->person();
        $b->configure();
        $b->people->sis->securityMail = true;
        $s = $b->service();
        $input = $b->input($p);
        $reason = 'Fictional verified directory mapping.';
        $review = $s->review($p->id, 0, $input, $reason);
        $operation = new EntityId($review['operation_id']);
        $s->confirm($p->id, 0, $input, $reason, $operation, $review['review_token']);
        $s->confirm($p->id, 0, $input, $reason, $operation, $review['review_token']);
        $rows = $b->people->sis->sql->rows(self::NOTICES);
        self::assertSame([AccountSecurityNotices::LINKED], array_column($rows, 'kind'));
        self::assertSame('o' . $operation->value, $rows[0]['change_ref']);
        self::assertStringNotContainsString($input['subject'], json_encode($rows));

        $mail = new SecurityNoticeMail();
        $this->worker($b->people->sis, $mail)->run();
        self::assertSame('Google sign-in was added to your campus account', $mail->sent[0]['subject']);
        self::assertStringNotContainsString($input['subject'], json_encode($mail->sent));
    }

    public function testWithoutTheApplicationKeyNothingIsRemembered(): void
    {
        $f = new PersonManagementFixture();
        $s = $f->sis;
        $browsers = new SignInBrowsers(
            new SqlSignInBrowserRepository($s->sql),
            $s->accountSecurityNotices(),
            $s->transactions,
            $s->clock,
            'short',
        );
        try {
            $browsers->recognize($f->person()->ownerUserId, $this->token('a'));
            self::fail('A browser was remembered without the application key.');
        } catch (\DomainException) {
        }
        self::assertSame([], $s->sql->rows(self::BROWSERS));
        self::assertSame([], $s->sql->rows('sis_sign_in_browser_accounts'));
    }

    private function token(string $seed): string
    {
        return hash('sha256', 'fictional-browser-' . $seed);
    }

    private function browsers(\SisFixture $s): SignInBrowsers
    {
        return new SignInBrowsers(
            new SqlSignInBrowserRepository($s->sql),
            $s->accountSecurityNotices(),
            $s->transactions,
            $s->clock,
            self::KEY,
        );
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
            new SqlSignInBrowserRepository($s->sql),
        );
    }
}
