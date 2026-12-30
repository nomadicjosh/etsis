<?php

declare(strict_types=1);

namespace Domain\Import\ValueObject;

use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/**
 * One reviewed opening balance row: a student's whole balance in the other system on its cutover date, for one term
 * and currency. A positive amount is owed to the school; a negative amount, or one in parentheses, is a credit.
 */
final readonly class OpeningBalanceImportRow
{
    public const array FIELDS = [
        'required' => ['external_id', 'term_code', 'currency', 'amount', 'as_of'],
        'optional' => ['student_source_id', 'institutional_id', 'memo'],
    ];
    public const int MAX_MINOR = 2_000_000_000;

    public string $externalId;
    public ?string $studentSourceId;
    public ?string $institutionalId;
    public string $termCode;
    public string $currency;
    public int $amountMinor;
    public string $asOf;
    public ?string $memo;

    /** @param array<string,string> $v */
    private function __construct(public int $row, #[\SensitiveParameter] array $v)
    {
        if ($row < 2 || $row > 5001) {
            throw new InvalidArgumentException(trans('Use at most 5,000 rows per import.'));
        }
        $this->externalId = trim($v['external_id'] ?? '');
        if (
            $this->externalId === '' || mb_strlen($this->externalId) > 80 ||
            SpreadsheetText::isFormula($this->externalId) || preg_match('/[\x00-\x1F\x7F]/u', $this->externalId) === 1
        ) {
            throw new InvalidArgumentException(trans('Each row needs a printable source ID up to 80 characters.'));
        }
        $this->studentSourceId = self::optional($v['student_source_id'] ?? '', 80);
        $this->institutionalId = self::optional($v['institutional_id'] ?? '', 40);
        if (($this->studentSourceId === null) === ($this->institutionalId === null)) {
            throw new InvalidArgumentException(trans(
                'Name the student by the source\'s student ID or by institutional ID, not both.',
            ));
        }
        $this->termCode = strtoupper(trim($v['term_code'] ?? ''));
        if (preg_match('/^[A-Z0-9\/._-]{1,22}$/D', $this->termCode) !== 1) {
            throw new InvalidArgumentException(trans('Use a term code of up to 22 letters, numbers or / . _ -.'));
        }
        $this->currency = strtoupper(trim($v['currency'] ?? ''));
        $digits = self::subunit($this->currency) ?? throw new InvalidArgumentException(trans(
            'Use a three-letter ISO currency code, such as USD.',
        ));
        $this->amountMinor = self::amount($v['amount'] ?? '', $digits);
        $asOf = trim($v['as_of'] ?? '');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $asOf);
        if ($date === false || $date->format('Y-m-d') !== $asOf) {
            throw new InvalidArgumentException(trans('Use the balance date as YYYY-MM-DD.'));
        }
        $this->asOf = $asOf;
        $this->memo = self::optional($v['memo'] ?? '', 191);
    }

    public static function subunit(string $currency): ?int
    {
        if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            return null;
        }
        $currencies = new \Money\Currencies\ISOCurrencies();
        $code = new \Money\Currency($currency);
        return $currencies->contains($code) ? $currencies->subunitFor($code) : null;
    }

    /**
     * Older exports write $1234.50, -1234.50, (1234.50) or 1234,50. Thousands separators are refused, because
     * 1,234 could mean one thousand or one point two three four; the amount is never guessed.
     */
    public static function amount(#[\SensitiveParameter] string $value, int $digits): int
    {
        $value = trim($value);
        $negative = false;
        if (preg_match('/^\((.*)\)$/D', $value, $m) === 1) {
            $negative = true;
            $value = trim($m[1]);
        }
        if (str_starts_with($value, '-')) {
            if ($negative) {
                throw new InvalidArgumentException(trans('Write a credit balance once, as -250.00 or (250.00).'));
            }
            $negative = true;
            $value = ltrim(substr($value, 1));
        }
        $value = trim(preg_replace('/^(?:\$|€|£|¥)|(?:\$|€|£|¥)$/u', '', $value) ?? '');
        if (str_starts_with($value, '-') || str_contains($value, '(')) {
            throw new InvalidArgumentException(trans('Write a credit balance once, as -250.00 or (250.00).'));
        }
        $pattern = $digits === 0 ? '/^(\d{1,12})$/D' : '/^(\d{1,12})(?:[.,](\d{1,' . $digits . '}))?$/D';
        if ($value === '' || preg_match($pattern, $value, $m) !== 1) {
            throw new InvalidArgumentException($digits === 0
                ? trans('Use a whole amount without thousands separators.')
                : str_replace('{digits}', (string) $digits, trans(
                    'Use an amount with at most {digits} decimals and no thousands separators.',
                )));
        }
        $minor = (int) $m[1] * (10 ** $digits) + (int) str_pad($m[2] ?? '0', $digits, '0');
        if ($minor > self::MAX_MINOR) {
            throw new InvalidArgumentException(trans('This amount is larger than a student account holds.'));
        }
        return $negative ? -$minor : $minor;
    }

    private static function optional(#[\SensitiveParameter] string $value, int $max): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (
            mb_strlen($value) > $max || !mb_check_encoding($value, 'UTF-8') ||
            preg_match('/[\x00-\x1F\x7F]/u', $value)
        ) {
            throw new InvalidArgumentException(trans('Use printable text within the column limits.'));
        }
        SpreadsheetText::refuseFormula($value);
        return $value;
    }

    /** @return array<string,int|string|null> */
    public function values(): array
    {
        return [
            'row' => $this->row,
            'external_id' => $this->externalId,
            'student_source_id' => $this->studentSourceId,
            'institutional_id' => $this->institutionalId,
            'term_code' => $this->termCode,
            'currency' => $this->currency,
            'amount_minor' => $this->amountMinor,
            'as_of' => $this->asOf,
            'memo' => $this->memo,
        ];
    }

    /** @param array<string,mixed> $row */
    public static function from(#[\SensitiveParameter] array $row): self
    {
        if (!is_int($row['row'] ?? null)) {
            throw new InvalidArgumentException(trans('Review the import again.'));
        }
        $values = [];
        foreach ([...self::FIELDS['required'], ...self::FIELDS['optional']] as $field) {
            $values[$field] = is_string($row[$field] ?? null) ? $row[$field] : '';
        }
        return new self($row['row'], $values);
    }
}
