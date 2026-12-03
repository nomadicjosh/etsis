<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\InstitutionalSignInException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\InstitutionalSessionFixture;

final class InstitutionalLoginSessionsTest extends TestCase
{
    private function fixture(string $provider = 'google'): InstitutionalSessionFixture
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalSessionFixture.php';
        return new InstitutionalSessionFixture($provider);
    }

    public static function providers(): iterable
    {
        yield 'Google' => ['google'];
        yield 'Microsoft' => ['microsoft'];
    }

    #[DataProvider('providers')]
    public function testVerifiedProviderLoginCreatesARequiredProtectedRevocableSisSession(string $provider): void
    {
        $f = $this->fixture($provider);
        $a = $f->attempt;
        $s = $a->bindings->people->sis;
        $events = $s->sql->rows('sis_history_events');
        $people = $s->sql->rows('sis_persons');
        $roles = $s->sql->rows('sis_access_user_roles');
        $cookie = $f->login();
        $request = (new \Laminas\Diactoros\ServerRequest())->withCookieParams(['USERSESSID' => $cookie->value]);
        $proof = $f->reader->read($request);
        self::assertEquals($cookie->proof, $proof);
        self::assertSame($provider, $proof->method);
        self::assertTrue($f->authority->permits($proof));
        self::assertTrue($f->authority->activeReference($proof->sessionId, $a->person->ownerUserId));
        $session = $f->sessions->byId($proof->sessionId);
        self::assertSame($a->person->id->value, $session->institutional->person->value);
        $row = $s->sql->one('sis_login_sessions', ['id' => $session->id->value]);
        self::assertStringNotContainsString($a->input['subject'], json_encode($row));
        self::assertStringNotContainsString($a->input['provider_email'], json_encode($row));
        self::assertStringNotContainsString($cookie->value, json_encode([$row, $cookie]));
        $s->access->actor = $a->person->ownerUserId;
        self::assertSame($session->id->value, $f->authority->current($proof)->id->value);
        $f->authority->revokeCurrent($proof);
        self::assertFalse($f->authority->permits($proof));
        self::assertFalse($f->authority->activeReference($session->id, $a->person->ownerUserId));
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertSame($people, $s->sql->rows('sis_persons'));
        self::assertSame($roles, $s->sql->rows('sis_access_user_roles'));
    }

    public static function revocations(): iterable
    {
        foreach (
            [
            'provider', 'students', 'role', 'secret', 'client', 'email', 'password', 'account', 'unlink',
            ] as $change
        ) {
            yield $change => [$change];
        }
    }

    #[DataProvider('revocations')]
    public function testCurrentSecurityChangesCloseBothCookieAndIntegrationSessionReferences(string $change): void
    {
        $f = $this->fixture();
        $a = $f->attempt;
        $s = $a->bindings->people->sis;
        if ($change === 'students') {
            $access = $a->bindings->people->access;
            $access->assign(GrantKind::UserRole, $a->person->ownerUserId, $access->roleNamed('staff')->id, false);
            $access->assign(GrantKind::UserRole, $a->person->ownerUserId, $access->roleNamed('student')->id, true);
            $application = $s->legacyApplication($a->person->id, $s->program, $s->term);
            $s->legacyAdmissionDecision($application->id, true);
            $s->legacyStudent($application->id);
            $a->setup['students_enabled'] = true;
            $a->configure();
        }
        $cookie = $f->login();
        self::assertTrue($f->authority->permits($cookie->proof));
        $version = $a->bindings->people->accounts->view($a->person->id)['version'];
        switch ($change) {
            case 'provider':
                $a->setup['enabled'] = false;
                $a->configure();
                $a->setup['enabled'] = true;
                $a->configure();
                break;
            case 'students':
                self::assertFalse($a->bindings->people->access->allows(
                    $a->person->ownerUserId->value,
                    'admin:dashboard'
                ));
                $a->setup['students_enabled'] = false;
                $a->configure();
                break;
            case 'role':
                $a->bindings->people->access->assign(
                    GrantKind::UserRole,
                    $a->person->ownerUserId,
                    $a->bindings->people->access->roleNamed('staff')->id,
                    false
                );
                break;
            case 'secret':
                $a->setup['client_secret'] = 'Fictional-new-session-secret';
                $a->configure();
                break;
            case 'client':
                $a->setup['client_id'] = 'fictional-other-client.apps.googleusercontent.com';
                $a->configure();
                break;
            case 'email':
                $a->bindings->people->accounts->email($a->person->id, 'changed@example.invalid', $version);
                break;
            case 'password':
                $a->bindings->people->accounts->password(
                    $a->person->id,
                    'Fictional changed account password.',
                    $version
                );
                break;
            case 'account':
                $a->bindings->people->accounts->signIn(
                    $a->person->id,
                    false,
                    $version,
                    EntityId::generate(),
                    'Fictional disable.'
                );
                $a->bindings->people->accounts->signIn(
                    $a->person->id,
                    true,
                    $version + 1,
                    EntityId::generate(),
                    'Fictional reenable.'
                );
                break;
            case 'unlink':
                $input = ['provider' => 'google', 'action' => 'unlinked', 'subject' => null, 'provider_email' => null,
                    'evidence_reference' => 'FICTIONAL-REMOVE', 'verified_identity' => true];
                $service = $a->bindings->service();
                $review = $service->review($a->person->id, 1, $input, 'Fictional unlink.');
                $service->confirm(
                    $a->person->id,
                    1,
                    $input,
                    'Fictional unlink.',
                    new EntityId($review['operation_id']),
                    $review['review_token']
                );
                break;
        }
        self::assertFalse($f->authority->permits($cookie->proof));
        self::assertFalse($f->authority->activeReference($cookie->proof->sessionId, $a->person->ownerUserId));
        self::assertNotNull($f->sessions->byId($cookie->proof->sessionId)->revokedAt);
    }

    public static function alterations(): iterable
    {
        foreach (['missing', 'ciphertext', 'method', 'expiry', 'owner', 'logout-reset'] as $change) {
            yield $change => [$change];
        }
    }

    #[DataProvider('alterations')]
    public function testMissingOrAlteredServerMetadataNeverFallsBackToPasswordAuthority(string $change): void
    {
        $f = $this->fixture();
        $cookie = $f->login();
        $a = $f->attempt;
        $s = $a->bindings->people->sis;
        $id = $cookie->proof->sessionId;
        match ($change) {
            'missing' => $s->sql->execute('DELETE FROM sis_login_sessions WHERE id = ?', [$id->value]),
            'ciphertext' => $s->sql->update(
                'sis_login_sessions',
                ['protected_auth' => 'fictional-altered'], ['id' => $id->value]
            ),
            'method' => $s->sql->update(
                'sis_login_sessions',
                ['auth_method' => 'password', 'protected_auth' => null], ['id' => $id->value]
            ),
            'expiry' => $s->sql->update(
                'sis_login_sessions',
                ['expires_at' => '2099-01-01T00:00:00Z'], ['id' => $id->value]
            ),
            'owner' => $s->sql->update('sis_login_sessions', ['user_id' => $s->user()->value], ['id' => $id->value]),
            'logout-reset' => (function () use ($f, $s, $id): void {
                $f->sessions->revoke($id, $s->clock->now()->getTimestamp());
                $s->sql->update('sis_login_sessions', ['revoked' => 0, 'revoked_at' => null], ['id' => $id->value]);
            })(),
        };
        self::assertFalse($f->authority->permits($cookie->proof));
        self::assertFalse($f->authority->activeReference($id, $a->person->ownerUserId));
    }

    public function testMaintenanceAllowsOnlyCurrentProtectedSuperForInstitutionalLogin(): void
    {
        $f = $this->fixture();
        $f->paused = true;
        try {
            $f->login();
            self::fail('Maintenance admitted institutional staff.');
        } catch (InstitutionalSignInException) {
            self::assertSame([], $f->attempt->bindings->people->sis->sql->rows('sis_login_sessions'));
        }
        $a = $f->attempt;
        $access = $a->bindings->people->access;
        $access->assign(GrantKind::UserRole, $a->person->ownerUserId, $access->roleNamed('super')->id, true);
        self::assertTrue($f->authority->permits($f->login()->proof));
    }
}
