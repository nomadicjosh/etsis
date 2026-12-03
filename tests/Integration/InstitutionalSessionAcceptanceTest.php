<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\InstitutionalSignInException;
use Domain\User\ValueObject\VerifiedLoginCookie;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\InstitutionalSessionFixture;

final class InstitutionalSessionAcceptanceTest extends TestCase
{
    private function fixture(): InstitutionalSessionFixture
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalSessionFixture.php';
        return new InstitutionalSessionFixture();
    }

    private function previous(InstitutionalSessionFixture $f): VerifiedLoginCookie
    {
        $a = $f->attempt;
        $s = $a->bindings->people->sis;
        $other = $a->bindings->person();
        $row = $s->sql->one('users', ['user_id' => $other->ownerUserId->value]);
        $proof = new VerifiedLoginCookie(
            hash('sha256', 'fictional-old-browser'),
            hash('sha256', $row['token']),
            $s->clock->now()->getTimestamp() + 3600
        );
        $original = $s->access->actor;
        $s->access->actor = $other->ownerUserId;
        $f->authority->current($proof);
        $s->access->actor = $original;
        return $proof;
    }

    public function testAccountSwitchRevokesThePreviouslyRegisteredPasswordSessionAtomically(): void
    {
        $f = $this->fixture();
        $previous = $this->previous($f);
        self::assertTrue($f->authority->permits($previous));
        $next = $f->login($previous);
        self::assertFalse($f->authority->permits($previous));
        self::assertTrue($f->authority->permits($next->proof));
        self::assertCount(2, $f->attempt->bindings->people->sis->sql->rows('sis_login_sessions'));
        self::assertSame(
            $f->attempt->person->ownerUserId->value,
            $f->sessions->byId($next->proof->sessionId)->user->value
        );
    }

    public static function auditChanges(): iterable
    {
        foreach (['audit', 'maintenance', 'settings', 'expiry', 'new-session', 'old-session', 'account'] as $change) {
            yield $change => [$change];
        }
    }

    #[DataProvider('auditChanges')]
    public function testFinalAcceptanceFailuresPreservePriorSessionAndBurnTheProtocolAttempt(string $change): void
    {
        $f = $this->fixture();
        $previous = $this->previous($f);
        $s = $f->attempt->bindings->people->sis;
        $before = array_map($s->sql->rows(...), [
            'sis_login_sessions', 'sis_history_events', 'sis_audit', 'sis_sso_settings',
        ]);
        $audit = $this->createStub(AuditTrail::class);
        $triggered = false;
        $audit->method('record')->willReturnCallback(function (
            EntityId $actor,
            string $action,
            EntityId $subject
        ) use (
            $f,
            $s,
            $previous,
            $change,
            &$triggered,
        ): void {
            if ($action !== 'auth.institutional_signed_in') {
                return;
            }
            $triggered = true;
            match ($change) {
                'audit' => throw new \RuntimeException('Fictional private audit failure.'),
                'maintenance' => $f->paused = true,
                'settings' => $f->attempt->configure(),
                'expiry' => $s->clock->time = $s->clock->time->modify('+2 hours'),
                'new-session' => $s->sql->execute('DELETE FROM sis_login_sessions WHERE id = ?', [$subject->value]),
                'old-session' => $s->sql->execute(
                    'DELETE FROM sis_login_sessions WHERE cookie_hash = ?',
                    [$previous->cookieHash]
                ),
                'account' => $f->attempt->bindings->people->accounts->password(
                    $f->attempt->person->id,
                    'Fictional changed password at audit.',
                    $f->attempt->bindings->people->accounts->view($f->attempt->person->id)['version']
                ),
            };
        });
        try {
            $f->login($previous, $audit);
            self::fail('Incomplete institutional session acceptance was reported as successful.');
        } catch (InstitutionalSignInException $error) {
            self::assertTrue($triggered);
            self::assertNull($error->getPrevious());
            self::assertSame($before, array_map(
                $s->sql->rows(...),
                ['sis_login_sessions', 'sis_history_events', 'sis_audit', 'sis_sso_settings']
            ));
            self::assertSame(1, $s->sql->rows('sis_sso_attempts')[0]['consumed']);
        }
    }

    public function testUnregisteredPriorCookieIsRefusedInsteadOfLeavingAnUnrevokedAccountSwitch(): void
    {
        $f = $this->fixture();
        $proof = new VerifiedLoginCookie(
            hash('sha256', 'fictional-unregistered'),
            hash('sha256', 'fictional-token'),
            $f->attempt->bindings->people->sis->clock->now()->getTimestamp() + 3600
        );
        $this->expectException(InstitutionalSignInException::class);
        $f->login($proof);
    }

    public static function cookieTags(): iterable
    {
        yield 'missing reference' => [['institutional_provider' => 'google']];
        yield 'missing provider' => [['institutional_session_id' => '00000000000000000000000001']];
        yield 'unknown method' => [[
            'institutional_provider' => 'untrusted', 'institutional_session_id' => '00000000000000000000000001',
        ]];
        yield 'malformed reference' => [[
            'institutional_provider' => 'google', 'institutional_session_id' => 'not-an-id',
        ]];
        yield 'unexpected metadata' => [['unrecognized' => true]];
    }

    #[DataProvider('cookieTags')]
    public function testMalformedProtectedCookieTagsCannotBeAcceptedAsOrdinaryPasswordCookies(array $tags): void
    {
        $f = $this->fixture();
        $value = \Defuse\Crypto\Crypto::encrypt(json_encode(
            ['version' => 1, 'token' => 'fictional-token',
            'expires' => $f->attempt->bindings->people->sis->clock->now()->getTimestamp() + 3600] + $tags,
            JSON_THROW_ON_ERROR
        ), \Defuse\Crypto\Key::loadFromAsciiSafeString($f->config->string('app.crypto_key')));
        $request = (new \Laminas\Diactoros\ServerRequest())->withCookieParams(['USERSESSID' => $value]);
        self::assertNull($f->reader->read($request));
    }
}
