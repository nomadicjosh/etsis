<?php

declare(strict_types=1);

namespace Domain\Finance\Enum;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Check = 'check';
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case WireTransfer = 'wire_transfer';
    case MoneyOrder = 'money_order';
    case PayPal = 'paypal';
    case Loan = 'loan';
    case Scholarship = 'scholarship';
    case Grant = 'grant';
    case Other = 'other';
    /** Only a balance brought forward from another system; staff never record it as a receipt. */
    case BalanceForward = 'balance_forward';

    /** @return list<self> Methods staff may record on a receipt. */
    public static function staffChoices(): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn(self $method): bool => $method !== self::BalanceForward,
        ));
    }
}
