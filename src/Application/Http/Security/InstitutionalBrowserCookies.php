<?php

declare(strict_types=1);

namespace Application\Http\Security;

use Domain\Communications\Service\MessageCipher;
use Domain\Shared\Service\Clock;
use Domain\User\Service\{EmailVerificationPolicy, InstitutionalSignInException};
use Domain\User\ValueObject\{InstitutionalAuthorizationRequest, InstitutionalLoginCookie, VerifiedLoginCookie};
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Qubus\Config\ConfigContainer;
use Qubus\Http\Cookies\{CookiesResponse, SameSite, SetCookieCollection};

final readonly class InstitutionalBrowserCookies
{
    public const string NAME = '__Host-ETSIS_SSO';

    public function __construct(
        private ConfigContainer $config,
        private MessageCipher $cipher,
        private Clock $clock,
        private EmailVerificationPolicy $origin,
    ) {
    }

    /** Refuse ambiguous cookie scope and unqualified HTTP/proxy or subdirectory installations. */
    public function assertReady(ServerRequestInterface $request): void
    {
        $origin = $this->origin->origin();
        $uri = $request->getUri();
        $name = $this->config->string('auth.cookie_name', 'USERSESSID');
        if (
            (parse_url($origin, PHP_URL_PATH) ?: '') !== ''
            || strtolower($uri->getScheme() . '://' . $uri->getAuthority()) !== strtolower($origin)
            || $uri->getScheme() !== 'https'
            || $this->config->getConfigKey('cookies.secure', true) !== true
            || $this->config->getConfigKey('cookies.path', '/') !== '/'
            || $this->config->getConfigKey('cookies.domain', '') !== ''
            || $this->config->getConfigKey('cookies.samesite', 'lax') !== 'lax'
            || $name === self::NAME || preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $name) !== 1
        ) {
            throw new InstitutionalSignInException();
        }
    }

    public function read(ServerRequestInterface $request): ?InstitutionalBrowserAttempt
    {
        try {
            $value = $request->getCookieParams()[self::NAME] ?? null;
            if (!is_string($value) || strlen($value) > 4096 || $value === '') {
                return null;
            }
            $d = json_decode($this->cipher->open($value), true, 6, JSON_THROW_ON_ERROR);
            $keys = [
                'purpose', 'provider', 'secret', 'state_hash', 'expires_at', 'previous_cookie_hash', 'continuation',
            ];
            if (!is_array($d) || count($d) !== count($keys) || array_diff($keys, array_keys($d)) !== []) {
                return null;
            }
            if (
                $d['purpose'] !== 'institutional-browser-attempt:1'
                || !in_array($d['provider'], ['google', 'microsoft'], true)
                || !self::hash($d['secret']) || !self::hash($d['state_hash'])
                || ($d['previous_cookie_hash'] !== null && !self::hash($d['previous_cookie_hash']))
                || !is_int($d['expires_at']) || $d['expires_at'] <= $this->clock->now()->getTimestamp()
                || $d['expires_at'] > $this->clock->now()->getTimestamp() + 600
                || !is_array($d['continuation'])
                || $d['continuation'] !== self::continuation($d['continuation'])
            ) {
                return null;
            }
            return new InstitutionalBrowserAttempt(
                $d['provider'],
                $d['secret'],
                $d['state_hash'],
                $d['expires_at'],
                $d['previous_cookie_hash'],
                $d['continuation']
            );
        } catch (\Throwable) {
            return null;
        }
    }

    public static function continuation(array $values): array
    {
        return ($values['continue'] ?? null) === 'apply'
        ? ['continue' => 'apply'] + ApplicationContinuation::selection($values) : [];
    }

    private static function hash(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }

    /** Prepare the cookie before returning the external redirect; no value is exposed in a response body. */
    public function pending(
        InstitutionalAuthorizationRequest $authorization,
        ?VerifiedLoginCookie $previous,
        array $continuation,
    ): SetCookieCollection {
        $value = $this->cipher->seal(json_encode([
            'purpose' => 'institutional-browser-attempt:1', 'provider' => $authorization->provider,
            'secret' => $authorization->browserSecret, 'state_hash' => $authorization->stateHash,
            'expires_at' => $authorization->expiresAt, 'previous_cookie_hash' => $previous?->cookieHash,
            'continuation' => self::continuation($continuation),
        ], JSON_THROW_ON_ERROR));
        return $this->cookie(self::NAME, $value, $authorization->expiresAt);
    }

    public function session(InstitutionalLoginCookie $cookie): SetCookieCollection
    {
        return $this->cookie(
            $this->config->string('auth.cookie_name', 'USERSESSID'),
            $cookie->value,
            $cookie->proof->expiresAt
        );
    }

    private function cookie(string $name, #[\SensitiveParameter] string $value, int $expires): SetCookieCollection
    {
        return SetCookieCollection::create($name, $value)->withPath('/')->withSecure()->withHttpOnly()
            ->withSameSite(SameSite::lax())->withExpires($expires)
            ->withMaxAge(max(0, $expires - $this->clock->now()->getTimestamp()));
    }

    public function clear(ResponseInterface $response): ResponseInterface
    {
        return CookiesResponse::set($response, $this->cookie(self::NAME, '', 1)->withMaxAge(0));
    }
}
