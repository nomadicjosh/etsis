<?php

declare(strict_types=1);

namespace Domain\Import\ValueObject;

use InvalidArgumentException;

/**
 * A staged import review's secret: 256 random bits as 64 lowercase hex characters. It travels only inside the
 * sealed review token; the server stores only its SHA-256 hash, and it never appears in logs or serialized output.
 */
final readonly class ImportReviewSecret implements \JsonSerializable
{
    public function __construct(#[\SensitiveParameter] public string $value)
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Invalid import review secret.');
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
