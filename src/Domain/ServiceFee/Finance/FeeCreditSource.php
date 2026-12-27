<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Finance;

use Domain\Finance\Enum\EntryType;
use Domain\Finance\Service\AccountSourceKind;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\PaymentDetails;
use Domain\ServiceFee\ValueObject\FeeCredit;
use Domain\Shared\ValueObject\EntityId;

/**
 * Account credit moved from a paid application or transcript fee. It stays tied to that fee: it cannot be
 * reversed, corrected or linked to a refund from the account side. Only the fee correction that records the
 * credit as made in error reverses it, naming that correction. Like any other credit on the account it can
 * later be refunded through the ordinary account refund.
 */
final readonly class FeeCreditSource implements AccountSourceKind
{
    public function key(): string
    {
        return FeeCredit::KEY;
    }

    public function validate(#[\SensitiveParameter] array $facts): void
    {
        new FeeCredit($facts);
    }

    public function operation(#[\SensitiveParameter] array $facts): EntityId
    {
        return new FeeCredit($facts)->operation();
    }

    public function type(#[\SensitiveParameter] array $facts): EntryType
    {
        return EntryType::Payment;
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
        return null;
    }

    public function entryLinks(string $operation, #[\SensitiveParameter] array $facts, StudentAccount $account): array
    {
        return ['service_fee_id' => $facts['fee_id']];
    }

    public function journalIdentity(#[\SensitiveParameter] array $facts): ?JournalId
    {
        return null;
    }
}
