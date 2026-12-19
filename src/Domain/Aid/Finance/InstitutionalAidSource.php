<?php

declare(strict_types=1);

namespace Domain\Aid\Finance;

use Domain\Aid\ValueObject\AidReceipt;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Enum\PaymentMethod;
use Domain\Finance\Service\AccountSourceKind;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\PaymentDetails;
use Domain\Shared\ValueObject\EntityId;

/** Institutional aid credited from a published package line; returned only through its original package. */
final readonly class InstitutionalAidSource implements AccountSourceKind
{
    public function key(): string
    {
        return 'aid_receipt';
    }

    public function validate(#[\SensitiveParameter] array $facts): void
    {
        new AidReceipt($facts);
    }

    public function operation(#[\SensitiveParameter] array $facts): EntityId
    {
        return new AidReceipt($facts)->operation();
    }

    public function type(#[\SensitiveParameter] array $facts): EntryType
    {
        return EntryType::Payment;
    }

    public function restrictsOrdinaryRefunds(#[\SensitiveParameter] array $facts): bool
    {
        return true;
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
        return new PaymentDetails(PaymentMethod::Grant, 'AID.' . $facts['package_id']);
    }

    public function entryLinks(string $operation, #[\SensitiveParameter] array $facts, StudentAccount $account): array
    {
        return ['aid_package_id' => $facts['package_id']];
    }

    public function journalIdentity(#[\SensitiveParameter] array $facts): ?JournalId
    {
        return null;
    }
}
