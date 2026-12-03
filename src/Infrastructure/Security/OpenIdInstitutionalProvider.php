<?php

declare(strict_types=1);

namespace Infrastructure\Security;

use Domain\Shared\Service\Clock;
use Domain\User\Service\InstitutionalIdentityProvider;
use Domain\User\Service\InstitutionalSignInException;
use Domain\User\ValueObject\InstitutionalIdentity;
use Domain\User\ValueObject\InstitutionalLoginChallenge;
use Domain\User\ValueObject\InstitutionalSsoConnection;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Throwable;

/** Fixed official endpoints, confidential authorization code/PKCE and locally verified ID tokens. */
final readonly class OpenIdInstitutionalProvider implements InstitutionalIdentityProvider
{
    private ClientInterface $http;

    public function __construct(private Clock $clock, ?ClientInterface $http = null)
    {
        $this->http = $http ?? new Client();
    }

    public function authorization(
        InstitutionalSsoConnection $connection,
        InstitutionalLoginChallenge $challenge,
    ): string {
        if (!$challenge->permits($connection, $this->clock->now()->getTimestamp())) {
            throw new InstitutionalSignInException();
        }
        $query = ['client_id' => $connection->clientId, 'redirect_uri' => $challenge->redirectUri,
            'response_type' => 'code', 'scope' => 'openid email profile', 'state' => $challenge->state,
            'nonce' => $challenge->nonce, 'code_challenge' => $challenge->challenge(),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account'];
        if ($connection->provider === 'google') {
            $query['hd'] = $connection->authority;
        } else {
            $query['response_mode'] = 'query';
        }
        return $this->endpoints($connection)['authorization'] . '?'
        . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function exchange(
        InstitutionalSsoConnection $connection,
        InstitutionalLoginChallenge $challenge,
        #[\SensitiveParameter] string $state,
        #[\SensitiveParameter] string $code,
    ): InstitutionalIdentity {
        try {
            $now = $this->clock->now()->getTimestamp();
            if (
                !$challenge->permits($connection, $now) || !hash_equals($challenge->state, $state)
                || strlen($code) < 1 || strlen($code) > 8192 || preg_match('/[^\x21-\x7e]/', $code)
            ) {
                throw new InstitutionalSignInException();
            }
            $endpoints = $this->endpoints($connection);
            $tokens = $this->json('POST', $endpoints['token'], [
                'form_params' => ['grant_type' => 'authorization_code', 'client_id' => $connection->clientId,
                    'client_secret' => $connection->clientSecret, 'redirect_uri' => $challenge->redirectUri,
                    'code' => $code, 'code_verifier' => $challenge->verifier],
            ], 131072);
            if (!is_string($tokens['id_token'] ?? null) || strlen($tokens['id_token']) > 32768) {
                throw new InstitutionalSignInException();
            }
            $jwks = $this->json('GET', $endpoints['keys'], [], 262144);
            if (
                !is_array($jwks['keys'] ?? null) || !array_is_list($jwks['keys'])
                || count($jwks['keys']) < 1 || count($jwks['keys']) > 50
            ) {
                throw new InstitutionalSignInException();
            }
            $keys = [];
            $ids = [];
            foreach ($jwks['keys'] as $key) {
                if (
                    !is_array($key) || ($key['kty'] ?? null) !== 'RSA'
                    || (isset($key['alg']) && $key['alg'] !== 'RS256')
                    || (isset($key['use']) && $key['use'] !== 'sig')
                ) {
                    continue;
                }
                if (
                    !is_string($key['kid'] ?? null) || $key['kid'] === '' || strlen($key['kid']) > 255
                    || isset($ids[$key['kid']])
                ) {
                    throw new InstitutionalSignInException();
                }
                $ids[$key['kid']] = true;
                $key['alg'] = 'RS256';
                $keys[] = $key;
            }
            // JWK only parses supplied key material. Token-supplied jku/x5u addresses are never fetched.
            $headers = new \stdClass();
            $claims = JWT::decode($tokens['id_token'], JWK::parseKeySet(['keys' => $keys], 'RS256'), $headers);
            if (($headers->alg ?? null) !== 'RS256' || isset($headers->crit)) {
                throw new InstitutionalSignInException();
            }
            return $this->identity($connection, $challenge, (array) $claims, $now);
        } catch (Throwable) {
            // SDK exceptions can contain complete tokens, form bodies or upstream responses.
            throw new InstitutionalSignInException();
        }
    }

    private function identity(
        InstitutionalSsoConnection $connection,
        InstitutionalLoginChallenge $challenge,
        #[\SensitiveParameter] array $claims,
        int $now,
    ): InstitutionalIdentity {
        $audience = $claims['aud'] ?? null;
        $audiences = is_string($audience) ? [$audience] : $audience;
        if (
            !is_array($audiences) || !array_is_list($audiences) || count($audiences) < 1 || count($audiences) > 10
            || !in_array($connection->clientId, $audiences, true)
            || (isset($claims['azp']) && $claims['azp'] !== $connection->clientId)
            || (count($audiences) > 1 && ($claims['azp'] ?? null) !== $connection->clientId)
            || !is_string($claims['nonce'] ?? null) || !hash_equals($challenge->nonce, $claims['nonce'])
            || !is_int($claims['iat'] ?? null) || $claims['iat'] > $now + 30
            || $claims['iat'] < $challenge->issuedAt - 60
            || !is_int($claims['exp'] ?? null) || $claims['exp'] <= $now || $claims['exp'] <= $claims['iat']
            || (isset($claims['nbf']) && (!is_int($claims['nbf']) || $claims['nbf'] > $now))
            || !is_string($claims['sub'] ?? null) || $claims['sub'] === '' || strlen($claims['sub']) > 255
            || preg_match('/[^\x21-\x7e]/', $claims['sub'])
            || !is_string($claims['email'] ?? null) || trim($claims['email']) !== $claims['email']
        ) {
            throw new InstitutionalSignInException();
        }
        foreach ($audiences as $value) {
            if (!is_string($value)) {
                throw new InstitutionalSignInException();
            }
        }
        $email = strtolower($claims['email']);
        if (!$connection->permitsEmail($email)) {
            throw new InstitutionalSignInException();
        }
        if ($connection->provider === 'google') {
            if (
                !in_array($claims['iss'] ?? null, ['https://accounts.google.com', 'accounts.google.com'], true)
                || ($claims['email_verified'] ?? null) !== true || ($claims['hd'] ?? null) !== $connection->authority
            ) {
                throw new InstitutionalSignInException();
            }
            return new InstitutionalIdentity('google', 'https://accounts.google.com', $claims['sub'], $email);
        }
        $issuer = 'https://login.microsoftonline.com/' . $connection->authority . '/v2.0';
        if (
            ($claims['iss'] ?? null) !== $issuer || ($claims['tid'] ?? null) !== $connection->authority
            || !in_array($claims['acct'] ?? null, [0, '0'], true)
            || !is_string($claims['oid'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/Di', $claims['oid']) !== 1
        ) {
            throw new InstitutionalSignInException();
        }
        return new InstitutionalIdentity('microsoft', $issuer, strtolower($claims['oid']), $email);
    }

    /** No institution input, token claim or discovery response can choose an arbitrary network host. */
    private function endpoints(InstitutionalSsoConnection $connection): array
    {
        if ($connection->provider === 'google') {
            return ['authorization' => 'https://accounts.google.com/o/oauth2/v2/auth',
                'token' => 'https://oauth2.googleapis.com/token',
                'keys' => 'https://www.googleapis.com/oauth2/v3/certs'];
        }
        $base = 'https://login.microsoftonline.com/' . $connection->authority;
        return ['authorization' => $base . '/oauth2/v2.0/authorize', 'token' => $base . '/oauth2/v2.0/token',
            'keys' => $base . '/discovery/v2.0/keys'];
    }

    /** @return array<string,mixed> */
    private function json(string $method, string $url, array $options, int $maximum): array
    {
        $response = $this->http->request($method, $url, $options + [
            'verify' => true, 'allow_redirects' => false, 'http_errors' => false, 'stream' => true,
            'timeout' => 8, 'connect_timeout' => 3, 'read_timeout' => 4, 'headers' => ['Accept' => 'application/json'],
        ]);
        $body = $response->getBody();
        try {
            if ($response->getStatusCode() !== 200) {
                throw new InstitutionalSignInException();
            }
            $bytes = '';
            while (!$body->eof()) {
                $chunk = $body->read(min(8192, $maximum + 1 - strlen($bytes)));
                if ($chunk === '' || strlen($bytes .= $chunk) > $maximum) {
                    throw new InstitutionalSignInException();
                }
            }
        } finally {
            $body->close();
        }
        $data = json_decode($bytes, true, 12, JSON_THROW_ON_ERROR);
        if (!is_array($data) || array_is_list($data)) {
            throw new InstitutionalSignInException();
        }
        return $data;
    }
}
