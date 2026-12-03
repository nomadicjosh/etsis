<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Shared\Service\Clock;
use Domain\User\Service\InstitutionalSignInException;
use Domain\User\ValueObject\InstitutionalLoginChallenge;
use Domain\User\ValueObject\InstitutionalSsoConnection;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Infrastructure\Security\OpenIdInstitutionalProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InstitutionalIdentityProviderTest extends TestCase
{
    private static string $privateKey;
    private static array $jwk;
    private const string CLIENT = '12345678-1234-1234-1234-123456789abc';
    private const string TENANT = '11111111-1111-1111-1111-111111111111';
    private const string OBJECT = '22222222-2222-2222-2222-222222222222';

    public static function setUpBeforeClass(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $privateKey = '';
        if ($key === false || !openssl_pkey_export($key, $privateKey)) {
            throw new \RuntimeException('A fictional signing key could not be generated.');
        }
        self::$privateKey = $privateKey;
        $details = openssl_pkey_get_details($key);
        self::$jwk = ['kty' => 'RSA', 'kid' => 'fictional-key', 'alg' => 'RS256', 'use' => 'sig',
            'n' => JWT::urlsafeB64Encode($details['rsa']['n']), 'e' => JWT::urlsafeB64Encode($details['rsa']['e'])];
    }

    private function connection(string $provider = 'google'): InstitutionalSsoConnection
    {
        return new InstitutionalSsoConnection(
            $provider,
            $provider === 'google' ? 'fictional.apps.googleusercontent.com' : self::CLIENT,
            'fictional-client-secret-never-real',
            $provider === 'google' ? 'fictional.example' : self::TENANT,
            ['fictional.example']
        );
    }

    private function clock(int $now): Clock
    {
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('@' . $now));
        return $clock;
    }

    private function claims(InstitutionalSsoConnection $c, InstitutionalLoginChallenge $challenge): array
    {
        return ['iss' => $c->provider === 'google' ? 'https://accounts.google.com'
            : 'https://login.microsoftonline.com/' . self::TENANT . '/v2.0',
            'aud' => $c->clientId, 'sub' => 'fictional-pairwise-subject', 'email' => 'Fictional@fictional.example',
            'iat' => time(), 'exp' => time() + 600, 'nonce' => $challenge->nonce,
            'email_verified' => true, 'hd' => 'fictional.example', 'tid' => self::TENANT,
            'oid' => self::OBJECT, 'acct' => 0, 'xms_edov' => true];
    }

    private function provider(array $responses, int $now, array &$requests): OpenIdInstitutionalProvider
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($requests));
        return new OpenIdInstitutionalProvider($this->clock($now), new Client(['handler' => $stack]));
    }

    private function responses(array $claims, ?array $keys = null, ?array $headers = null): array
    {
        // The SDK encoder rejects malformed time claims before signing. Construct those fictional
        // signed fixtures with its signing primitive so the actual verifier still sees them.
        $head = array_replace(['typ' => 'JWT', 'alg' => 'RS256', 'kid' => 'fictional-key'], $headers ?? []);
        $input = JWT::urlsafeB64Encode(json_encode($head, JSON_THROW_ON_ERROR)) . '.'
        . JWT::urlsafeB64Encode(json_encode($claims, JSON_THROW_ON_ERROR));
        $token = $input . '.' . JWT::urlsafeB64Encode(JWT::sign($input, self::$privateKey, 'RS256'));
        return [new Response(200, [], json_encode(['id_token' => $token,
            'access_token' => 'fictional-access-token-discarded'], JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode(['keys' => $keys ?? [self::$jwk]], JSON_THROW_ON_ERROR))];
    }

    public static function providers(): iterable
    {
        yield 'Google Workspace' => ['google'];
        yield 'single-tenant Microsoft' => ['microsoft'];
    }

    #[DataProvider('providers')]
    public function testSignedCodeExchangeProducesOnlyTheStableVerifiedIdentity(string $name): void
    {
        $now = time();
        $connection = $this->connection($name);
        $challenge = InstitutionalLoginChallenge::issue(
            $connection,
            'https://campus.example.invalid/auth/callback/',
            $now
        );
        $requests = [];
        $provider = $this->provider($this->responses($this->claims($connection, $challenge)), $now, $requests);
        $authorization = $provider->authorization($connection, $challenge);
        parse_str(parse_url($authorization, PHP_URL_QUERY), $query);
        self::assertSame('code', $query['response_type']);
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertSame($challenge->challenge(), $query['code_challenge']);
        self::assertSame($challenge->nonce, $query['nonce']);
        self::assertArrayNotHasKey('client_secret', $query);
        self::assertArrayNotHasKey('code_verifier', $query);
        $identity = $provider->exchange($connection, $challenge, $challenge->state, 'fictional-authorization-code');
        self::assertSame('fictional@fictional.example', $identity->email);
        self::assertSame($name === 'google' ? 'fictional-pairwise-subject' : self::OBJECT, $identity->subject);
        self::assertSame($name, $identity->provider);
        self::assertSame($name === 'google', $identity->emailAuthoritative);
        self::assertCount(2, $requests);
        parse_str((string) $requests[0]['request']->getBody(), $sent);
        self::assertSame($challenge->verifier, $sent['code_verifier']);
        self::assertSame($connection->clientSecret, $sent['client_secret']);
        self::assertSame('https', $requests[0]['request']->getUri()->getScheme());
        self::assertFalse($requests[0]['options']['allow_redirects']);
        self::assertTrue($requests[0]['options']['verify']);
        self::assertSame('{"institutional_identity":"[protected]"}', json_encode($identity, JSON_THROW_ON_ERROR));
        self::assertSame(
            '{"institutional_sso_connection":"[protected]"}',
            json_encode($connection, JSON_THROW_ON_ERROR)
        );
        self::assertSame(
            '{"institutional_login_challenge":"[protected]"}',
            json_encode($challenge, JSON_THROW_ON_ERROR)
        );
    }

    public static function invalidClaims(): iterable
    {
        foreach (['google', 'microsoft'] as $provider) {
            foreach (
                ['iss' => 'https://attacker.example.invalid', 'aud' => 'wrong-client', 'nonce' => 'wrong-nonce',
                'iat' => 'not-an-integer', 'exp' => 1, 'sub' => '', 'email' => 'other@different.example',
                'nbf' => 'not-an-integer', 'azp' => 'wrong-presenter'] as $claim => $value
            ) {
                yield $provider . ' ' . $claim => [$provider, $claim, $value];
            }
        }
        yield 'Google verification is required' => ['google', 'email_verified', false];
        yield 'Google verification is typed' => ['google', 'email_verified', 'true'];
        yield 'Google hosted domain is required' => ['google', 'hd', null];
        yield 'Google other Workspace is refused' => ['google', 'hd', 'different.example'];
        yield 'Microsoft tenant is required' => ['microsoft', 'tid', null];
        yield 'Microsoft object is required' => ['microsoft', 'oid', null];
        yield 'Microsoft object must be valid' => ['microsoft', 'oid', 'not-an-object'];
        yield 'Microsoft guest is refused' => ['microsoft', 'acct', 1];
        yield 'Microsoft member status is required' => ['microsoft', 'acct', null];
    }

    #[DataProvider('invalidClaims')]
    public function testSignedTokensCannotBypassClaimValidation(string $name, string $key, mixed $value): void
    {
        $now = time();
        $connection = $this->connection($name);
        $challenge = InstitutionalLoginChallenge::issue($connection, 'https://campus.example.invalid/callback/', $now);
        $claims = $this->claims($connection, $challenge);
        $claims[$key] = $value;
        $requests = [];
        $provider = $this->provider($this->responses($claims), $now, $requests);
        $this->expectException(InstitutionalSignInException::class);
        $provider->exchange($connection, $challenge, $challenge->state, 'fictional-code');
    }

    public static function rejectedChallenges(): iterable
    {
        yield 'wrong state' => ['state'];
        yield 'expired at ten minutes' => ['expiry'];
        yield 'clock went backwards' => ['future'];
        yield 'credentials changed' => ['credentials'];
        yield 'authority changed' => ['authority'];
    }

    #[DataProvider('rejectedChallenges')]
    public function testInvalidAttemptBindingIsRejectedBeforeAnyProviderRequest(string $change): void
    {
        $now = time();
        $c = $this->connection();
        $challenge = InstitutionalLoginChallenge::issue($c, 'https://campus.example.invalid/callback/', $now);
        $state = $change === 'state' ? str_repeat('f', 64) : $challenge->state;
        if (in_array($change, ['credentials', 'authority'], true)) {
            $c = new InstitutionalSsoConnection(
                'google',
                $c->clientId,
                $change === 'credentials' ? 'different-fictional-secret' : $c->clientSecret,
                $change === 'authority' ? 'other.example' : $c->authority,
                $c->emailDomains
            );
        }
        $clock = $change === 'expiry' ? $now + 600 : ($change === 'future' ? $now - 1 : $now);
        $requests = [];
        try {
            $this->provider([], $clock, $requests)->exchange($c, $challenge, $state, 'fictional-code');
            self::fail('An invalid attempt reached its provider.');
        } catch (InstitutionalSignInException $error) {
            self::assertSame([], $requests);
            self::assertNull($error->getPrevious());
        }
    }

    public function testKeyConfusionCriticalHeadersAndUpstreamDetailsAreRefusedWithoutRetention(): void
    {
        $now = time();
        $c = $this->connection();
        $challenge = InstitutionalLoginChallenge::issue($c, 'https://campus.example.invalid/callback/', $now);
        $claims = $this->claims($c, $challenge);
        $cases = [
            $this->responses($claims, [self::$jwk, self::$jwk]),
            $this->responses($claims, [array_replace(self::$jwk, ['alg' => 'HS256'])]),
            $this->responses($claims, headers: ['crit' => ['unsupported-extension']]),
            [new Response(503, [], 'fictional-upstream-secret-and-recipient')],
            [new Response(200, [], str_repeat('x', 131073))],
        ];
        foreach ($cases as $responses) {
            $requests = [];
            try {
                $this->provider($responses, $now, $requests)
                    ->exchange($c, $challenge, $challenge->state, 'fictional-code');
                self::fail('Invalid keys, headers or transport returned an identity.');
            } catch (InstitutionalSignInException $error) {
                self::assertNull($error->getPrevious());
                self::assertStringNotContainsString('fictional-upstream', $error->getMessage());
                self::assertStringNotContainsString($c->clientSecret, $error->getMessage());
            }
        }
    }

    public function testTokenSuppliedKeyUrlsCannotCauseAnAdditionalNetworkRequest(): void
    {
        $now = time();
        $c = $this->connection();
        $challenge = InstitutionalLoginChallenge::issue($c, 'https://campus.example.invalid/callback/', $now);
        $requests = [];
        $responses = $this->responses($this->claims($c, $challenge), headers: [
            'jku' => 'https://attacker.example.invalid/keys', 'x5u' => 'http://127.0.0.1/private',
        ]);
        $identity = $this->provider($responses, $now, $requests)
                    ->exchange($c, $challenge, $challenge->state, 'fictional-code');
        self::assertSame('google', $identity->provider);
        self::assertSame(['oauth2.googleapis.com', 'www.googleapis.com'], array_map(
            static fn(array $entry): string => $entry['request']->getUri()->getHost(),
            $requests
        ));
    }

    public function testMicrosoftEmailNeverBecomesAnAuthoritativeLinkFromOptionalClaimsOrRoleClaims(): void
    {
        $now = time();
        $c = $this->connection('microsoft');
        $challenge = InstitutionalLoginChallenge::issue($c, 'https://campus.example.invalid/callback/', $now);
        $claims = $this->claims($c, $challenge);
        unset($claims['xms_edov']);
        $claims['roles'] = ['super', 'staff'];
        $claims['preferred_username'] = 'someone-else@fictional.example';
        $claims['idp'] = 'https://fictional-institution.example/federation';
        $requests = [];
        $identity = $this->provider($this->responses($claims), $now, $requests)
            ->exchange($c, $challenge, $challenge->state, 'fictional-code');
        self::assertFalse($identity->emailAuthoritative);
        self::assertSame(self::OBJECT, $identity->subject);
        self::assertSame('fictional@fictional.example', $identity->email);
        self::assertFalse(property_exists($identity, 'roles'));
    }

    public static function invalidSignatures(): iterable
    {
        yield 'tampered payload' => ['tamper'];
        yield 'unsigned token' => ['unsigned'];
        yield 'symmetric substitution' => ['symmetric'];
        yield 'unknown key' => ['unknown'];
    }

    #[DataProvider('invalidSignatures')]
    public function testTheProtocolRequiresARealAsymmetricSignatureWithTheTrustedKey(string $kind): void
    {
        $now = time();
        $c = $this->connection();
        $challenge = InstitutionalLoginChallenge::issue($c, 'https://campus.example.invalid/callback/', $now);
        $claims = $this->claims($c, $challenge);
        $token = JWT::encode($claims, self::$privateKey, 'RS256', $kind === 'unknown' ? 'unknown' : 'fictional-key');
        if ($kind === 'tamper') {
            $parts = explode('.', $token);
            $claims['email'] = 'other-person@fictional.example';
            $parts[1] = JWT::urlsafeB64Encode(json_encode($claims, JSON_THROW_ON_ERROR));
            $token = implode('.', $parts);
        } elseif ($kind === 'unsigned') {
            $token = JWT::urlsafeB64Encode('{"alg":"none"}') . '.'
            . JWT::urlsafeB64Encode(json_encode($claims, JSON_THROW_ON_ERROR)) . '.';
        } elseif ($kind === 'symmetric') {
            $token = JWT::encode($claims, str_repeat('fictional-symmetric-secret', 3), 'HS256', 'fictional-key');
        }
        $responses = [new Response(200, [], json_encode(['id_token' => $token], JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode(['keys' => [self::$jwk]], JSON_THROW_ON_ERROR))];
        $requests = [];
        $this->expectException(InstitutionalSignInException::class);
        $this->provider($responses, $now, $requests)
                    ->exchange($c, $challenge, $challenge->state, 'fictional-code');
    }
}
