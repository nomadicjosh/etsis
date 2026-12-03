<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\User\Service\InstitutionalSignInException;
use Firebase\JWT\JWT;
use GuzzleHttp\{Client, HandlerStack, Middleware};
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Infrastructure\Security\OpenIdInstitutionalProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\InstitutionalAttemptFixture;

final class InstitutionalAttemptAcceptanceTest extends TestCase
{
    public static function providers(): iterable
    {
        yield 'Google' => ['google'];
        yield 'Microsoft' => ['microsoft'];
    }

    #[DataProvider('providers')]
    public function testActualSignedTokenVerificationConnectsConsumedAttemptsToTheProtectedOwner(string $name): void
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalAttemptFixture.php';
        $f = new InstitutionalAttemptFixture($name);
        $s = $f->bindings->people->sis;
        $now = time();
        $s->clock->time = new \DateTimeImmutable('@' . $now);
        $http = new MockHandler();
        $history = [];
        $stack = HandlerStack::create($http);
        $stack->push(Middleware::history($history));
        $service = $f->service(new OpenIdInstitutionalProvider($s->clock, new Client(['handler' => $stack])));
        $request = $service->begin($name);
        parse_str(parse_url($request->authorizationUrl, PHP_URL_QUERY), $parameters);
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $private = '';
        if ($key === false || !openssl_pkey_export($key, $private)) {
            throw new \RuntimeException('A fictional signing key could not be generated.');
        }
        $details = openssl_pkey_get_details($key);
        $jwk = ['kty' => 'RSA', 'kid' => 'fictional-attempt-key', 'alg' => 'RS256', 'use' => 'sig',
            'n' => JWT::urlsafeB64Encode($details['rsa']['n']), 'e' => JWT::urlsafeB64Encode($details['rsa']['e'])];
        $claims = ['iss' => $f->identity()->issuer, 'sub' => $f->input['subject'], 'aud' => $f->setup['client_id'],
            'email' => $f->input['provider_email'], 'iat' => $now, 'exp' => $now + 600, 'nonce' => $parameters['nonce'],
            'email_verified' => true, 'hd' => $f->setup['authority'], 'tid' => $f->setup['authority'],
            'oid' => $f->input['subject'], 'acct' => 0];
        $token = JWT::encode($claims, $private, 'RS256', 'fictional-attempt-key');
        $http->append(
            new Response(200, [], json_encode(['id_token' => $token,
            'access_token' => 'fictional-discarded-access-token'], JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode(['keys' => [$jwk]], JSON_THROW_ON_ERROR))
        );
        $events = $s->sql->rows('sis_history_events');
        $owner = $service->exchange(
            $name,
            $parameters['state'],
            'fictional-code',
            $request->browserSecret,
            static fn($bound) => $bound->account->user->value
        );
        self::assertSame($f->person->ownerUserId->value, $owner);
        self::assertSame([], $s->sql->rows('sis_sso_attempts'));
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertCount(2, $history);
        self::assertSame(
            $name === 'google' ? 'oauth2.googleapis.com' : 'login.microsoftonline.com',
            $history[0]['request']->getUri()->getHost()
        );
        self::assertSame([], $s->sql->rows('sis_login_sessions'));
    }

    public static function localChanges(): iterable
    {
        foreach (['expiry', 'settings', 'checkpoint'] as $change) {
            yield $change => [$change];
        }
    }

    #[DataProvider('localChanges')]
    public function testFinalSourcesAndCheckpointAreVerifiedAfterAtomicAcceptance(string $change): void
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalAttemptFixture.php';
        $f = new InstitutionalAttemptFixture();
        $s = $f->bindings->people->sis;
        $service = $f->service();
        $request = $service->begin('google');
        $before = array_map($s->sql->rows(...), ['sis_audit', 'sis_sso_settings', 'sis_sso_setting_receipts']);
        $called = false;
        try {
            $service->exchange(
                'google',
                $f->state($request),
                'fictional-code',
                $request->browserSecret,
                function () use ($f, $s, $change, &$called): void {
                    $called = true;
                    $s->audit->record($s->access->actor, 'fictional.session_acceptance', $f->person->id);
                    match ($change) {
                        'expiry' => $s->clock->time = $s->clock->time->modify('+10 minutes'),
                        'settings' => $f->configure(),
                        'checkpoint' => $s->sql->execute('DELETE FROM sis_sso_attempts'),
                    };
                }
            );
            self::fail('A moved final source was accepted.');
        } catch (InstitutionalSignInException) {
            self::assertTrue($called);
            self::assertSame($before, array_map(
                $s->sql->rows(...),
                ['sis_audit', 'sis_sso_settings', 'sis_sso_setting_receipts']
            ));
            self::assertSame(1, $s->sql->rows('sis_sso_attempts')[0]['consumed']);
        }
    }
}
