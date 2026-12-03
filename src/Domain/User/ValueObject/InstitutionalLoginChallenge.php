<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

/** Server-created, short-lived protocol state. The browser receives only the authorization URL. */
final readonly class InstitutionalLoginChallenge implements \JsonSerializable
{
    private function __construct(
        public string $connectionFingerprint,
        public string $redirectUri,
        #[\SensitiveParameter] public string $state,
        #[\SensitiveParameter] public string $nonce,
        #[\SensitiveParameter] public string $verifier,
        public int $issuedAt,
    ) {
        $parts = parse_url($redirectUri);
        if (
            strlen($redirectUri) > 2048 || !is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query'])
            || isset($parts['fragment']) || preg_match('/[\x00-\x20\x7f\\\\]/', $redirectUri)
            || filter_var($redirectUri, FILTER_VALIDATE_URL) === false || $issuedAt < 1
            || $issuedAt > PHP_INT_MAX - 600
        ) {
            throw new \InvalidArgumentException('A canonical HTTPS callback and server time are required.');
        }
        foreach ([$connectionFingerprint, $state, $nonce, $verifier] as $value) {
            if (preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
                throw new \InvalidArgumentException('Use a server-created institutional challenge.');
            }
        }
    }

    public static function issue(InstitutionalSsoConnection $connection, string $redirectUri, int $now): self
    {
        return new self(
            $connection->fingerprint(),
            $redirectUri,
            bin2hex(random_bytes(32)),
            bin2hex(random_bytes(32)),
            bin2hex(random_bytes(32)),
            $now
        );
    }

    /** Only authenticated private attempt storage may supply these fields. */
    public static function restore(#[\SensitiveParameter] array $fields): self
    {
        $keys = array_keys($fields);
        sort($keys);
        if ($keys !== ['connectionFingerprint', 'issuedAt', 'nonce', 'redirectUri', 'state', 'verifier']) {
            throw new \InvalidArgumentException('Use a complete protected institutional challenge.');
        }
        return new self(...$fields);
    }

    public function challenge(): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $this->verifier, true)), '+/', '-_'), '=');
    }

    public function permits(InstitutionalSsoConnection $connection, int $now): bool
    {
        return hash_equals($this->connectionFingerprint, $connection->fingerprint())
        && $now >= $this->issuedAt && $now - $this->issuedAt < 600;
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return ['institutional_login_challenge' => '[protected]'];
    }
}
