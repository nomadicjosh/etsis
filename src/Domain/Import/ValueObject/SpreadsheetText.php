<?php

declare(strict_types=1);

namespace Domain\Import\ValueObject;

use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Imported text that a spreadsheet would run as a formula when staff later export it (CSV injection). */
final class SpreadsheetText
{
    public static function isFormula(#[\SensitiveParameter] string $value): bool
    {
        return preg_match('/^[=+\-@\t\r]/u', $value) === 1;
    }

    /** Refuse rather than silently alter: the source system should hold the corrected value too. */
    public static function refuseFormula(#[\SensitiveParameter] string $value): void
    {
        if (self::isFormula($value)) {
            throw new InvalidArgumentException(trans('A value cannot begin with =, +, - or @.'));
        }
    }
}
