<?php

declare(strict_types=1);

namespace Domain\Transcript\ValueObject;

use Domain\Shared\Exception\ValidationException;

/**
 * Institution-selected reasons to hold an official transcript: hold codes that block it and an optional balance
 * limit. Both are off by default. Unofficial records are never held by these rules.
 */
final readonly class TranscriptHoldRules
{
    public const int MAX_CODES = 30;

    /** @var list<string> Upper-case, trimmed and sorted hold codes. */
    public array $holdCodes;

    /**
     * @param list<mixed> $holdCodes
     * @param array{amount_minor:int,currency:string}|null $balanceLimit Hold when the balance due in this currency is
     *     greater than the amount.
     */
    public function __construct(array $holdCodes = [], public ?array $balanceLimit = null)
    {
        if (!array_is_list($holdCodes) || count($holdCodes) > self::MAX_CODES) {
            self::invalidCodes();
        }
        $codes = [];
        foreach ($holdCodes as $code) {
            if (
                !is_string($code) || !mb_check_encoding($code, 'UTF-8') || trim($code) === ''
                || mb_strlen(trim($code)) > 22 || preg_match('/[\x00-\x1F\x7F]/', $code)
            ) {
                self::invalidCodes();
            }
            $codes[] = self::code($code);
        }
        if (count(array_unique($codes)) !== count($codes)) {
            self::invalidCodes();
        }
        sort($codes, SORT_STRING);
        $this->holdCodes = $codes;
        if ($balanceLimit !== null) {
            if (
                count($balanceLimit) !== 2
                || !is_int($balanceLimit['amount_minor'] ?? null)
                || $balanceLimit['amount_minor'] < 0
                || $balanceLimit['amount_minor'] > 100000000000
                || !is_string($balanceLimit['currency'] ?? null)
                || preg_match('/^[A-Z]{3}$/D', $balanceLimit['currency']) !== 1
            ) {
                throw new ValidationException([[
                    'field' => 'balance_limit',
                    'message' => 'Enter a balance limit of zero or more and a three-letter currency code.',
                ]]);
            }
        }
    }

    /** The comparison form of a hold code: trimmed and upper case. */
    public static function code(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    public function configured(): bool
    {
        return $this->holdCodes !== [] || $this->balanceLimit !== null;
    }

    public function blocks(string $code): bool
    {
        return in_array(self::code($code), $this->holdCodes, true);
    }

    /** @return array{hold_codes:list<string>,balance_limit:array{amount_minor:int,currency:string}|null} */
    public function describe(): array
    {
        return [
            'hold_codes' => $this->holdCodes,
            'balance_limit' => $this->balanceLimit === null ? null : [
                'amount_minor' => $this->balanceLimit['amount_minor'],
                'currency' => $this->balanceLimit['currency'],
            ],
        ];
    }

    /** @param mixed $data */
    public static function fromArray(mixed $data): self
    {
        if (
            !is_array($data) || count($data) !== 2 || !array_key_exists('hold_codes', $data)
            || !array_key_exists('balance_limit', $data) || !is_array($data['hold_codes'])
            || ($data['balance_limit'] !== null && !is_array($data['balance_limit']))
        ) {
            throw new \RuntimeException('The transcript hold rules could not be verified.');
        }
        $rules = new self($data['hold_codes'], $data['balance_limit']);
        if ($rules->describe() !== $data) {
            throw new \RuntimeException('The transcript hold rules are not canonical.');
        }
        return $rules;
    }

    private static function invalidCodes(): never
    {
        throw new ValidationException([[
            'field' => 'hold_codes',
            'message' => 'Use up to 30 distinct hold codes of up to 22 characters each.',
        ]]);
    }
}
