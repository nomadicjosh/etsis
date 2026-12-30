<?php

declare(strict_types=1);

namespace Domain\Finance\Service;

use Domain\Finance\Enum\EntryType;
use Domain\Finance\Enum\PaymentMethod;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\BalanceForward;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\PaymentDetails;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/**
 * A balance brought forward from another system. An amount owed is a charge and a credit balance a payment-type
 * credit, neither of them qualified tuition or a payment received for the 1098-T. Once posted it is changed like
 * other entries: reverse it, or credit part of a brought-forward charge, with a reason; the original stays.
 */
final readonly class BalanceForwardSource implements AccountSourceKind
{
    public function key(): string
    {
        return BalanceForward::KEY;
    }

    public function validate(#[\SensitiveParameter] array $facts): void
    {
        new BalanceForward($facts);
    }

    public function operation(#[\SensitiveParameter] array $facts): EntityId
    {
        return new BalanceForward($facts)->operation();
    }

    public function type(#[\SensitiveParameter] array $facts): EntryType
    {
        return EntryType::from(new BalanceForward($facts)->facts['type']);
    }

    public function restrictsOrdinaryRefunds(#[\SensitiveParameter] array $facts): bool
    {
        return false;
    }

    public function limitedByAvailableCredit(#[\SensitiveParameter] array $facts): bool
    {
        return true;
    }

    public function admit(#[\SensitiveParameter] array $facts, StudentAccount $account): void
    {
    }

    public function paymentDetails(#[\SensitiveParameter] array $facts): ?PaymentDetails
    {
        // The method marks the credit as brought forward, so reports and the 1098-T never treat it as money received.
        return $facts['type'] === 'payment' ? new PaymentDetails(PaymentMethod::BalanceForward) : null;
    }

    public function entryLinks(string $operation, #[\SensitiveParameter] array $facts, StudentAccount $account): array
    {
        return ['balance_forward' => true, 'charge_source_label' => trans('Balance brought forward'),
            'balance_forward_source' => $facts['source'], 'balance_forward_record' => $facts['source_record'],
            'balance_forward_as_of' => $facts['as_of']];
    }

    public function journalIdentity(#[\SensitiveParameter] array $facts): ?JournalId
    {
        return null;
    }
}
