<?php

declare(strict_types=1);

namespace Domain\Aid\Finance;

use Domain\Aid\ValueObject\PellReceipt;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Enum\PaymentMethod;
use Domain\Finance\Service\AccountSourceKind;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\PaymentDetails;
use Domain\Shared\ValueObject\EntityId;

/** An approved Pell account credit; reduced only by protected program returns. */
final readonly class PellCreditSource implements AccountSourceKind
{
    public function key(): string
    {
        return 'pell_receipt';
    }

    public function validate(#[\SensitiveParameter] array $facts): void
    {
        new PellReceipt($facts);
    }

    public function operation(#[\SensitiveParameter] array $facts): EntityId
    {
        return new PellReceipt($facts)->operation();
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
        return new PaymentDetails(PaymentMethod::Grant, 'PELL.' . $facts['award_id']);
    }

    public function entryLinks(string $operation, #[\SensitiveParameter] array $facts, StudentAccount $account): array
    {
        return ['pell_award_id' => $facts['award_id'], 'pell_returned_minor' => self::returned($operation, $account)];
    }

    public function journalIdentity(#[\SensitiveParameter] array $facts): ?JournalId
    {
        return null;
    }

    /** Amount of one Pell credit already reduced by recorded program returns on this account. */
    public static function returned(string $operation, StudentAccount $account): int
    {
        $returned = 0;
        foreach ($account->sources('pell_cash_receipt') as $receipt) {
            if ($receipt->facts['kind'] !== 'return_program') {
                continue;
            }
            foreach ($receipt->facts['credit_allocations'] as $row) {
                if (PellReceipt::forAction(new EntityId($row['id']))->value === $operation) {
                    $returned += $row['amount_minor'];
                }
            }
        }
        return $returned;
    }
}
