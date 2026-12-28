<?php

declare(strict_types=1);

namespace Domain\Transcript\ValueObject;

use Domain\Shared\Exception\ValidationException;
use JsonException;

use function Codefy\Framework\Helpers\trans;

/**
 * Where a printed official transcript is mailed. International: only a recipient, a first address line, a city and a
 * country are required, because many countries have no region or postal code. It is stored only encrypted and is never
 * logged; the summary names the recipient and place without the street lines.
 */
final readonly class MailingAddress
{
    /** Field => [required, maximum characters]. The order is the canonical stored order. */
    private const array FIELDS = [
        'name' => [true, 120],
        'organization' => [false, 120],
        'line1' => [true, 120],
        'line2' => [false, 120],
        'city' => [true, 80],
        'region' => [false, 80],
        'postal_code' => [false, 20],
        'country' => [true, 60],
    ];

    /** @param array<string, string> $fields */
    private function __construct(private array $fields)
    {
    }

    /**
     * Reads the address the student entered, as the JSON object the request form sends.
     *
     * @throws ValidationException
     */
    public static function fromJson(#[\SensitiveParameter] string $json): self
    {
        try {
            $value = strlen($json) > 4096 ? null : json_decode($json, true, 2, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $value = null;
        }
        if (!is_array($value) || array_is_list($value) && $value !== []) {
            throw new ValidationException([
                ['field' => 'recipient', 'message' => trans('Enter the mailing address for this transcript.')],
            ]);
        }
        return self::fromArray($value);
    }

    /**
     * @param array<mixed> $value
     * @throws ValidationException
     */
    public static function fromArray(#[\SensitiveParameter] array $value): self
    {
        $errors = [];
        $fields = [];
        foreach (array_keys($value) as $key) {
            if (!is_string($key) || !isset(self::FIELDS[$key])) {
                $errors[] = ['field' => 'recipient', 'message' => trans('Enter only the mailing address fields.')];
                break;
            }
        }
        foreach (self::FIELDS as $key => [$required, $maximum]) {
            $raw = $value[$key] ?? '';
            $text = is_string($raw) && preg_match('//u', $raw) === 1
            ? trim((string) preg_replace('/\s+/u', ' ', $raw))
            : null;
            if ($text === null || preg_match('/\p{C}/u', $text) === 1) {
                $errors[] = ['field' => 'address_' . $key, 'message' => self::invalid($key)];
                continue;
            }
            if ($required && $text === '') {
                $errors[] = ['field' => 'address_' . $key, 'message' => self::missing($key)];
                continue;
            }
            if (mb_strlen($text) > $maximum) {
                $errors[] = [
                    'field' => 'address_' . $key,
                    'message' => sprintf(trans('Use %d characters or fewer.'), $maximum),
                ];
                continue;
            }
            if ($key === 'postal_code' && $text !== '' && preg_match('/^[\p{L}\p{N}][\p{L}\p{N} -]*$/u', $text) !== 1) {
                $errors[] = ['field' => 'address_' . $key, 'message' => self::invalid($key)];
                continue;
            }
            $fields[$key] = $text;
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return new self($fields);
    }

    /** The canonical stored form: every field in a fixed order, so the same address always seals to the same text. */
    public function toJson(): string
    {
        return json_encode($this->fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array<string, string> Every field, for staff preparing the envelope. */
    public function toArray(): array
    {
        return $this->fields;
    }

    /** @return array{name: string, organization: string, city: string, country: string} For the owner: no street. */
    public function summary(): array
    {
        return [
            'name' => $this->fields['name'],
            'organization' => $this->fields['organization'],
            'city' => $this->fields['city'],
            'country' => $this->fields['country'],
        ];
    }

    private static function missing(string $key): string
    {
        return match ($key) {
            'name' => trans('Enter the recipient’s name.'),
            'line1' => trans('Enter the first line of the street address.'),
            'city' => trans('Enter the city or town.'),
            default => trans('Enter the country.'),
        };
    }

    private static function invalid(string $key): string
    {
        return $key === 'postal_code'
        ? trans('Enter the postal code using letters, numbers, spaces or hyphens.')
        : trans('Remove unsupported characters from this field.');
    }
}
