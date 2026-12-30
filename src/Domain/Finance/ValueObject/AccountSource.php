<?php

declare(strict_types=1);

namespace Domain\Finance\ValueObject;

use Domain\Finance\Service\AccountSourceKind;
use Domain\Finance\Service\AccountSourceKinds;
use Domain\Shared\ValueObject\EntityId;
use DomainException;
use InvalidArgumentException;
use LogicException;

/**
 * Protected facts for an account posting funded outside the student account, such as aid, grants or
 * money moved from a paid application or transcript fee.
 * Finance recognizes the recorded metadata keys and enforces the generic posting contract. The context that
 * owns a source registers its meaning through AccountSourceKind; Finance never depends on that context.
 */
final readonly class AccountSource implements \JsonSerializable
{
    /**
     * Metadata keys under which external sources are recorded on account postings. A posting carrying any of
     * them remains source-bound when its originating context is not installed, so it is never treated as an
     * ordinary refundable payment.
     */
    public const array KEYS = [
        'aid_receipt', 'pell_receipt', 'pell_cash_receipt', 'service_fee_credit', 'balance_forward',
    ];

    /** Reversal metadata keys that retain an originating return, keyed by the returnable source key. */
    public const array RETURN_KEYS = [
        'aid_receipt' => 'aid_return',
        // A fee credit recorded in error is reversed only by the fee correction that names it.
        'service_fee_credit' => 'service_fee_correction',
    ];

    /** @param array<string, mixed> $facts */
    public function __construct(public string $key, #[\SensitiveParameter] public array $facts)
    {
        if (
            !in_array($key, self::KEYS, true) || !is_int($facts['minor'] ?? null) || $facts['minor'] < 1 ||
            !is_string($facts['currency'] ?? null)
        ) {
            throw new InvalidArgumentException('A recorded account source is required.');
        }
        new Money($facts['minor'], $facts['currency']);
        if (array_key_exists('account_id', $facts)) {
            new EntityId($facts['account_id']);
        }
    }

    /**
     * The single external source retained in account posting metadata, if any.
     *
     * @param array<string, mixed> $metadata
     */
    public static function recorded(#[\SensitiveParameter] array $metadata): ?self
    {
        $keys = array_values(array_intersect(self::KEYS, array_keys($metadata)));
        if (count($keys) > 1) {
            throw new DomainException('An account posting retains at most one external source.');
        }
        return $keys === [] ? null : new self($keys[0], $metadata[$keys[0]]);
    }

    /** The registered meaning of this source, or null when its originating context is not installed. */
    public function kind(): ?AccountSourceKind
    {
        return AccountSourceKinds::for($this->key);
    }

    public function amount(): Money
    {
        return new Money($this->facts['minor'], $this->facts['currency']);
    }

    public function returnKey(): ?string
    {
        return self::RETURN_KEYS[$this->key] ?? null;
    }

    /** @return array<string, string> */
    public function jsonSerialize(): array
    {
        return [$this->key => '[protected]'];
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return $this->jsonSerialize();
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new LogicException('Store a protected account source only through its account history.');
    }
}
