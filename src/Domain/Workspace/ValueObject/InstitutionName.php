<?php

declare(strict_types=1);

namespace Domain\Workspace\ValueObject;

use Domain\Shared\Exception\ValidationException;

use function Codefy\Framework\Helpers\trans;

/** A single-line institution name of up to 120 characters; an empty value clears the setting. */
final readonly class InstitutionName
{
    public const int MAXIMUM = 120;

    private function __construct(public ?string $value)
    {
    }

    public static function from(string $input): self
    {
        if (!mb_check_encoding($input, 'UTF-8') || preg_match('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u', $input) === 1) {
            throw self::invalid();
        }
        $value = trim((string) preg_replace('/\s+/u', ' ', $input));
        if ($value === '') {
            return new self(null);
        }
        if (mb_strlen($value) > self::MAXIMUM) {
            throw self::invalid();
        }
        return new self($value);
    }

    /** Stored values pass the same rules; anything else reads as unset rather than reaching a message. */
    public static function stored(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        try {
            return self::from($value)->value;
        } catch (ValidationException) {
            return null;
        }
    }

    private static function invalid(): ValidationException
    {
        return new ValidationException([['field' => 'name', 'message' => trans(
            'Use a single-line institution name of up to 120 characters.'
        )]]);
    }
}
