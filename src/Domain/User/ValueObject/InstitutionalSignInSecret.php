<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

use InvalidArgumentException;

/**
 * A one-time institutional sign-in secret the controller generates: 256 random bits as 64 lowercase hex
 * characters. The browser attempt cookie carries it and the server stores only its hash. A read-back seals what
 * the controller needs under it, so no query result ever carries a usable secret.
 */
final readonly class InstitutionalSignInSecret implements \JsonSerializable
{
    private const string PURPOSE = 'etsis-institutional-sign-in-handoff:1';

    public function __construct(#[\SensitiveParameter] public string $value)
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Invalid institutional sign-in secret.');
        }
    }

    public static function generate(): self
    {
        return new self(bin2hex(random_bytes(32)));
    }

    public function hash(): string
    {
        return hash('sha256', $this->value);
    }

    /** Authenticated encryption under a key derived from this secret; only its holder can open the result. */
    public function seal(#[\SensitiveParameter] string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return sodium_bin2base64(
            $nonce . sodium_crypto_secretbox($plain, $nonce, $this->key()),
            SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING
        );
    }

    public function open(#[\SensitiveParameter] string $sealed): string
    {
        try {
            $raw = sodium_base642bin($sealed, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (\Throwable) {
            throw new InvalidArgumentException('Invalid institutional sign-in handoff.');
        }
        $plain = strlen($raw) > SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ? sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key()
        ) : false;
        if (!is_string($plain)) {
            throw new InvalidArgumentException('Invalid institutional sign-in handoff.');
        }
        return $plain;
    }

    private function key(): string
    {
        return sodium_crypto_generichash(self::PURPOSE, hex2bin($this->value), SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    /** @return array<string, string> */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['secret' => '[redacted]'];
    }
}
