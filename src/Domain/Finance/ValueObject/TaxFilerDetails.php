<?php

declare(strict_types=1);

namespace Domain\Finance\ValueObject;

use Domain\Shared\Exception\ValidationException;

use function Codefy\Framework\Helpers\trans;

/**
 * The institution's details as the filer of Form 1098-T, and which recorded load bands and academic levels answer
 * boxes 8 and 9. The employer identification number is never truncated on a form, so it is kept whole and sealed.
 */
final readonly class TaxFilerDetails
{
    public const array FIELDS = ['ein', 'contact_phone', 'address_line1', 'address_line2', 'city', 'region',
        'postal_code', 'country_code', 'half_time_bands', 'graduate_levels'];

    /** @param list<string> $halfTimeBands
     *  @param list<string> $graduateLevels */
    private function __construct(
        public string $ein,
        public string $contactPhone,
        public string $addressLine1,
        public string $addressLine2,
        public string $city,
        public string $region,
        public string $postalCode,
        public string $countryCode,
        public array $halfTimeBands,
        public array $graduateLevels,
    ) {
    }

    /**
     * Staff input; an empty EIN keeps the one already saved.
     *
     * @param array<string,mixed> $input
     */
    public static function fromInput(#[\SensitiveParameter] array $input, ?self $current = null): self
    {
        $errors = [];
        $text = static function (string $field, int $limit, bool $required) use ($input, &$errors): string {
            $value = $input[$field] ?? '';
            $value = is_string($value) ? trim(preg_replace('/\s+/u', ' ', $value) ?? '') : '';
            if (
                !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $limit
                || preg_match('/[\x00-\x1F\x7F]/', $value) === 1 || ($required && $value === '')
            ) {
                $errors[] = ['field' => $field, 'message' => str_replace(
                    '{limit}',
                    (string) $limit,
                    trans('Enter a valid value of up to {limit} characters.'),
                )];
                return '';
            }
            return $value;
        };
        $ein = preg_replace('/\D/', '', is_string($input['ein'] ?? null) ? $input['ein'] : '') ?? '';
        if ($ein === '' && $current !== null) {
            $ein = $current->ein;
        }
        if (preg_match('/^\d{9}$/D', $ein) !== 1) {
            $errors[] = ['field' => 'ein', 'message' => trans('Enter the nine-digit employer identification number.')];
        }
        $phone = $text('contact_phone', 40, true);
        if ($phone !== '' && preg_match('/^[0-9+().\-\s]{7,40}$/D', $phone) !== 1) {
            $errors[] = ['field' => 'contact_phone', 'message' => trans('Enter the office telephone number.')];
        }
        $line1 = $text('address_line1', 120, true);
        $line2 = $text('address_line2', 120, false);
        $city = $text('city', 80, true);
        $region = $text('region', 80, false);
        $postal = $text('postal_code', 20, false);
        $country = strtoupper($text('country_code', 2, true));
        if ($country !== '' && preg_match('/^[A-Z]{2}$/D', $country) !== 1) {
            $errors[] = ['field' => 'country_code', 'message' => trans('Enter a two-letter country code.')];
        }
        $codes = static function (string $field, int $limit) use ($input, &$errors): array {
            $raw = $input[$field] ?? [];
            $raw = is_string($raw) ? preg_split('/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) : $raw;
            if (!is_array($raw) || count($raw) > 12) {
                $errors[] = ['field' => $field, 'message' => trans('List up to twelve codes.')];
                return [];
            }
            $values = [];
            foreach ($raw as $code) {
                $pattern = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,' . ($limit - 1) . '}$/D';
                if (!is_string($code) || preg_match($pattern, $code) !== 1) {
                    $errors[] = ['field' => $field,
                        'message' => trans('Use letters, numbers, dots, dashes or underscores.')];
                    return [];
                }
                $values[$code] = $code;
            }
            return array_values($values);
        };
        $bands = $codes('half_time_bands', 32);
        $levels = $codes('graduate_levels', 40);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return new self($ein, $phone, $line1, $line2, $city, $region, $postal, $country, $bands, $levels);
    }

    /** @param array<string,mixed> $data */
    public static function fromStored(#[\SensitiveParameter] array $data): ?self
    {
        if ($data === []) {
            return null;
        }
        return self::fromInput($data);
    }

    /** @return array<string,mixed> */
    public function stored(): array
    {
        return ['ein' => $this->ein, 'contact_phone' => $this->contactPhone, 'address_line1' => $this->addressLine1,
            'address_line2' => $this->addressLine2, 'city' => $this->city, 'region' => $this->region,
            'postal_code' => $this->postalCode, 'country_code' => $this->countryCode,
            'half_time_bands' => $this->halfTimeBands, 'graduate_levels' => $this->graduateLevels];
    }

    /** As shown on screens: the number is masked to its last four digits. */
    public function view(): array
    {
        return ['ein_masked' => '**-***' . substr($this->ein, -4)] + array_diff_key($this->stored(), ['ein' => true]);
    }

    /** As printed on the form, where the filer's number is shown in full. */
    public function formattedEin(): string
    {
        return substr($this->ein, 0, 2) . '-' . substr($this->ein, 2);
    }

    public function __debugInfo(): array
    {
        return ['tax_filer' => '[protected]'];
    }
}
