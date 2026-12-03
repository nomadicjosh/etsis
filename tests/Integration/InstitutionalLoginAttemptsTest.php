<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\{InstitutionalAttemptData, InstitutionalSignInException};
use Domain\User\ValueObject\InstitutionalLoginChallenge;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\InstitutionalAttemptFixture;

final class InstitutionalLoginAttemptsTest extends TestCase
{
    private function fixture(string $provider = 'google'): InstitutionalAttemptFixture
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalAttemptFixture.php';
        return new InstitutionalAttemptFixture($provider);
    }

    public static function providers(): iterable
    {
        yield 'Google' => ['google'];
        yield 'Microsoft' => ['microsoft'];
    }

    #[DataProvider('providers')]
    public function testSingleUseBrowserBoundExchangeErasesSecretsAndAcceptsOnlyTheExistingOwner(string $provider): void
    {
        $f = $this->fixture($provider);
        $s = $f->bindings->people->sis;
        $service = $f->service();
        $before = $s->sql->rows('sis_history_events');
        $request = $service->begin($provider);
        $state = $f->state($request);
        $row = $s->sql->rows('sis_sso_attempts')[0];
        self::assertSame(0, $row['consumed']);
        self::assertStringNotContainsString($request->browserSecret, json_encode($row));
        self::assertStringNotContainsString($state, json_encode($row));
        self::assertStringNotContainsString($f->setup['client_secret'], $s->dropCipher->open($row['protected_data']));
        self::assertStringNotContainsString($state, json_encode($request));
        $f->duringExchange = function (InstitutionalLoginChallenge $challenge) use ($f, $s): void {
            self::assertFalse($s->sql->inTransaction());
            $row = $s->sql->rows('sis_sso_attempts')[0];
            self::assertSame(1, $row['consumed']);
            self::assertNull(new InstitutionalAttemptData($s->dropCipher)->open($row)['challenge']);
            self::assertStringNotContainsString($challenge->verifier, $s->dropCipher->open($row['protected_data']));
            self::assertSame(1, $f->exchanges);
        };
        $owner = $service->exchange(
            $provider,
            $state,
            'fictional-code',
            $request->browserSecret,
            static fn($authority) => $authority->account->user->value
        );
        self::assertSame($f->person->ownerUserId->value, $owner);
        self::assertSame([], $s->sql->rows('sis_sso_attempts'));
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        $this->refused(fn() => $service->exchange(
            $provider,
            $state,
            'fictional-code',
            $request->browserSecret,
            static fn() => true
        ));
        self::assertSame(1, $f->exchanges);
    }

    private function refused(\Closure $operation): void
    {
        try {
            $operation();
            self::fail('An invalid institutional sign-in attempt was accepted.');
        } catch (InstitutionalSignInException $error) {
            self::assertNull($error->getPrevious());
            self::assertStringNotContainsString('upstream diagnostic', $error->getMessage());
        }
    }

    public static function wrongInputs(): iterable
    {
        foreach (
            [
            'browser', 'state', 'provider', 'unknown-provider', 'malformed-browser', 'malformed-state',
            ] as $change
        ) {
            yield $change => [$change];
        }
    }

    #[DataProvider('wrongInputs')]
    public function testUnrelatedCallbacksCannotConsumeTheLegitimateAttempt(string $change): void
    {
        $f = $this->fixture();
        $service = $f->service();
        $request = $service->begin('google');
        $state = $f->state($request);
        $browser = $request->browserSecret;
        $provider = 'google';
        match ($change) {
            'browser' => $browser = str_repeat('a', 64),
            'state' => $state = str_repeat('b', 64),
            'provider' => $provider = 'microsoft',
            'unknown-provider' => $provider = 'untrusted',
            'malformed-browser' => $browser = 'not-a-cookie',
            'malformed-state' => $state = 'not-a-state',
        };
        $before = $f->bindings->people->sis->sql->rows('sis_sso_attempts');
        $this->refused(fn() => $service->exchange($provider, $state, 'fictional-code', $browser, static fn() => true));
        self::assertSame($before, $f->bindings->people->sis->sql->rows('sis_sso_attempts'));
        self::assertSame(0, $f->exchanges);
    }

    public static function beforeChanges(): iterable
    {
        foreach (['expired', 'clock-back', 'settings', 'off', 'origin', 'ciphertext', 'header'] as $change) {
            yield $change => [$change];
        }
    }

    #[DataProvider('beforeChanges')]
    public function testMatchingStaleOrCorruptAttemptsAreDisposedBeforeAnyProviderCall(string $change): void
    {
        $f = $this->fixture();
        $service = $f->service();
        $request = $service->begin('google');
        $s = $f->bindings->people->sis;
        $row = $s->sql->rows('sis_sso_attempts')[0];
        match ($change) {
            'expired' => $s->clock->time = $s->clock->time->modify('+10 minutes'),
            'clock-back' => $s->clock->time = $s->clock->time->modify('-1 second'),
            'settings' => $f->configure(),
            'off' => (function () use ($f): void {
                $f->setup['enabled'] = false;
                $f->configure();
            })(),
            'origin' => $f->origin = 'https://changed.example.invalid',
            'ciphertext' => $s->sql->update(
                'sis_sso_attempts',
                ['protected_data' => 'fictional-altered'], ['id' => $row['id']]
            ),
            'header' => $s->sql->update(
                'sis_sso_attempts',
                ['expires_at' => '2099-01-01T00:00:00Z'],
                ['id' => $row['id']]
            ),
        };
        $this->refused(fn() => $service->exchange(
            'google',
            $f->state($request),
            'fictional-code',
            $request->browserSecret,
            static fn() => true
        ));
        self::assertSame(0, $f->exchanges);
        foreach ($s->sql->rows('sis_sso_attempts') as $saved) {
            self::assertSame(1, $saved['consumed']);
            self::assertNull(new InstitutionalAttemptData($s->dropCipher)->open($saved)['challenge']);
        }
    }

    public static function remoteChanges(): iterable
    {
        foreach (['failure', 'cancel', 'restart', 'settings', 'account', 'unlink', 'expiry'] as $change) {
            yield $change => [$change];
        }
    }

    #[DataProvider('remoteChanges')]
    public function testRemoteFailureOrConcurrentChangesNeverRestoreTheConsumedAttempt(string $change): void
    {
        $f = $this->fixture();
        $service = $f->service();
        $request = $service->begin('google');
        $state = $f->state($request);
        $s = $f->bindings->people->sis;
        $f->duringExchange = function () use ($f, $service, $request, $change, $s): void {
            match ($change) {
                'failure' => $f->providerFailure = true,
                'cancel' => $service->cancel($request->browserSecret),
                'restart' => $service->begin('google', $request->browserSecret),
                'settings' => $f->configure(),
                'account' => $f->bindings->people->accounts->signIn($f->person->id, false,
                    $f->bindings->people->accounts->view($f->person->id)['version'],
                    EntityId::generate(), 'Fictional disable.'),
                'expiry' => $s->clock->time = $s->clock->time->modify('+10 minutes'),
                'unlink' => (function () use ($f): void {
                    $input = ['provider' => 'google', 'action' => 'unlinked',
                        'subject' => null, 'provider_email' => null,
                        'evidence_reference' => 'FICTIONAL-REMOVAL', 'verified_identity' => true];
                    $service = $f->bindings->service();
                    $r = $service->review($f->person->id, 1, $input, 'Fictional unlink.');
                    $service->confirm(
                        $f->person->id,
                        1,
                        $input,
                        'Fictional unlink.',
                        new EntityId($r['operation_id']),
                        $r['review_token']
                    );
                })(),
            };
        };
        $called = false;
        $this->refused(fn() => $service->exchange(
            'google',
            $state,
            'fictional-code',
            $request->browserSecret,
            function () use (&$called): void {
            $called = true;
            }
        ));
        self::assertFalse($called);
        $this->refused(fn() => $service->exchange(
            'google',
            $state,
            'fictional-code',
            $request->browserSecret,
            static fn() => true
        ));
        self::assertSame(1, $f->exchanges);
    }

    public function testFailureDuringAtomicAcceptanceRollsBackLocalWritesButNotConsumption(): void
    {
        $f = $this->fixture();
        $service = $f->service();
        $request = $service->begin('google');
        $s = $f->bindings->people->sis;
        $before = $s->sql->rows('sis_audit');
        $this->refused(fn() => $service->exchange(
            'google',
            $f->state($request),
            'fictional-code',
            $request->browserSecret,
            function () use ($s, $f): void {
                $s->audit->record($s->access->actor, 'fictional.session_acceptance', $f->person->id);
                throw new \RuntimeException('Fictional local acceptance failure.');
            }
        ));
        self::assertSame($before, $s->sql->rows('sis_audit'));
        $row = $s->sql->rows('sis_sso_attempts')[0];
        self::assertSame(1, $row['consumed']);
        self::assertNull(new InstitutionalAttemptData($s->dropCipher)->open($row)['challenge']);
    }

    public function testAmbientTransactionsCannotResurrectConsumedAttempts(): void
    {
        $f = $this->fixture();
        $service = $f->service();
        $request = $service->begin('google');
        $s = $f->bindings->people->sis;
        $before = $s->sql->rows('sis_sso_attempts');
        $this->refused(fn() => $s->transactions->run(fn() => $service->exchange(
            'google',
            $f->state($request),
            'fictional-code',
            $request->browserSecret,
            static fn() => true
        )));
        self::assertSame(0, $f->exchanges);
        self::assertSame($before, $s->sql->rows('sis_sso_attempts'));
    }

    public function testCancellationAndReplacementAffectOnlyThePossessedBrowserSecret(): void
    {
        $f = $this->fixture();
        $service = $f->service();
        $a = $service->begin('google');
        $b = $service->begin('google');
        $service->cancel(null);
        $service->cancel(str_repeat('f', 64));
        self::assertCount(2, $f->bindings->people->sis->sql->rows('sis_sso_attempts'));
        $service->begin('google', $a->browserSecret);
        self::assertCount(2, $f->bindings->people->sis->sql->rows('sis_sso_attempts'));
        $this->refused(fn() => $service->exchange(
            'google',
            $f->state($a),
            'fictional-code',
            $a->browserSecret,
            static fn() => true
        ));
        $service->cancel($b->browserSecret);
        self::assertCount(1, $f->bindings->people->sis->sql->rows('sis_sso_attempts'));
    }
}
