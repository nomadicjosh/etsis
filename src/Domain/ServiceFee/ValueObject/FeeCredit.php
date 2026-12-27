<?php

declare(strict_types=1);

namespace Domain\ServiceFee\ValueObject;

use Domain\Finance\ValueObject\AccountSource;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;

/**
 * Money already paid on a service fee and moved to the person's student account as account credit.
 * It is neither a cash refund nor a new receipt: the original fee payment and charge stay recorded.
 */
final readonly class FeeCredit
{
    public const string KEY = 'service_fee_credit';

    /** @param array<string, mixed> $facts */
    public function __construct(#[\SensitiveParameter] public array $facts)
    {
        LedgerSchema::keys(
            $facts,
            ['fee_id', 'event_id', 'operation_id', 'payment_id', 'account_id', 'minor', 'currency'],
        );
        foreach (['fee_id', 'event_id', 'operation_id', 'payment_id', 'account_id'] as $key) {
            if (!is_string($facts[$key])) {
                throw new \InvalidArgumentException('A recorded fee credit is required.');
            }
            new EntityId($facts[$key]);
        }
        FeeSchema::amount($facts['minor']);
        new Money($facts['minor'], $facts['currency']);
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
