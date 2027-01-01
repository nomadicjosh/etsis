<?php

declare(strict_types=1);

namespace Domain\Workspace\ValueObject;

use Domain\Shared\Exception\ValidationException;

use function Codefy\Framework\Helpers\trans;

/**
 * An optional plain-text note printed on every enrollment verification letter, such as how a third party can reach
 * the registrar. Up to 500 characters on a single paragraph; an empty value clears it.
 */
final readonly class EnrollmentVerificationNote
{
    public const int MAXIMUM = 500;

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

    /** Stored values pass the same rules; anything else reads as unset rather than reaching a letter. */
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
        return new ValidationException([['field' => 'note', 'message' => trans(
            'Use a single paragraph of plain text of up to 500 characters for the letter note.'
        )]]);
    }
}
