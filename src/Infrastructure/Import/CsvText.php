<?php

declare(strict_types=1);

namespace Infrastructure\Import;

/** Shared CSV text handling for reviewed imports. */
final class CsvText
{
    /** Spreadsheet programs often save UTF-8 with a byte-order mark; it is not part of the first column name. */
    public static function withoutBom(#[\SensitiveParameter] string $csv): string
    {
        return str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv;
    }
}
