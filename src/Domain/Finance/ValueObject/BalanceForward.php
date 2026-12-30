<?php

declare(strict_types=1);

namespace Domain\Finance\ValueObject;

use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

/**
 * A student's balance brought forward from another system when the school moved to etsis. It is one posting for
 * the whole earlier balance: an amount owed is a charge and a credit balance is a payment-type credit. It never
 * recreates the other system's charges or payments. The verification decision that accepted it is named, and the
 * other system's cutover date is kept as a fact; the posting itself is recorded when staff verified it.
 */
final readonly class BalanceForward
{
    public const string KEY = 'balance_forward';
    public const array FIELDS = ['record_id', 'event_id', 'operation_id', 'account_id', 'minor', 'currency', 'type',
        'source', 'source_record', 'as_of', 'counterpart_id'];

    /** @param array<string, mixed> $facts */
    public function __construct(#[\SensitiveParameter] public array $facts)
    {
        LedgerSchema::keys($facts, self::FIELDS);
        foreach (['record_id', 'event_id', 'operation_id', 'account_id'] as $key) {
            if (!is_string($facts[$key])) {
                throw new InvalidArgumentException('A recorded balance brought forward is required.');
            }
            new EntityId($facts[$key]);
        }
        if (
            !is_int($facts['minor']) || $facts['minor'] < 1 || !is_string($facts['currency']) ||
            !in_array($facts['type'], ['charge', 'payment'], true) ||
            !is_string($facts['source']) || preg_match('/^[a-z0-9._-]{1,80}$/D', $facts['source']) !== 1 ||
            !is_string($facts['source_record']) || trim($facts['source_record']) === '' ||
            mb_strlen($facts['source_record']) > 80 || preg_match('/[\x00-\x1F\x7F]/', $facts['source_record']) === 1 ||
            !is_string($facts['as_of']) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $facts['as_of']) !== 1
        ) {
            throw new InvalidArgumentException('A recorded balance brought forward is required.');
        }
        new Money($facts['minor'], $facts['currency']);
        if ($facts['counterpart_id'] !== null) {
            if (!is_string($facts['counterpart_id'])) {
                throw new InvalidArgumentException('A recorded balance brought forward is required.');
            }
            new EntityId($facts['counterpart_id']);
        }
    }

    public function accountSource(): AccountSource
    {
        return new AccountSource(self::KEY, $this->facts);
    }

    public function operation(): EntityId
    {
        return new EntityId($this->facts['operation_id']);
    }
}
