<?php

declare(strict_types=1);

namespace Domain\Lms\ValueObject;

use InvalidArgumentException;

/**
 * A one-use Moodle launch secret: 256 random bits as 64 lowercase hex characters. The browser receives it once;
 * the server stores only its SHA-256 hash, and it never appears in logs or serialized output.
 */
final readonly class MoodleLaunchTicket implements \JsonSerializable
{
    public function __construct(#[\SensitiveParameter] public string $value)
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Invalid Moodle launch ticket.');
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
        return ['ticket' => '[redacted]'];
    }
}
