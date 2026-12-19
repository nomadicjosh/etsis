<?php

declare(strict_types=1);

namespace Domain\Aid\Finance;

use Domain\Aid\ValueObject\PellCashPaymentRules;
use Domain\Aid\ValueObject\PellCashReceipt;
use Domain\Aid\ValueObject\PellReceipt;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Enum\PaymentMethod;
use Domain\Finance\Service\AccountSourceKind;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\PaymentDetails;
use Domain\Shared\ValueObject\EntityId;
use DomainException;

use function Codefy\Framework\Helpers\trans;

/** Actual Pell recipient cash: payment, restoration, check void or program return. */
final readonly class PellCashSource implements AccountSourceKind
{
    public function key(): string
    {
        return 'pell_cash_receipt';
    }

    public function validate(#[\SensitiveParameter] array $facts): void
    {
        new PellCashReceipt($facts);
    }

    public function operation(#[\SensitiveParameter] array $facts): EntityId
    {
        return new PellCashReceipt($facts)->operation();
    }

    public function type(#[\SensitiveParameter] array $facts): EntryType
    {
        return new PellCashReceipt($facts)->type();
    }

    public function restrictsOrdinaryRefunds(#[\SensitiveParameter] array $facts): bool
    {
        return false;
    }

    /** Recipient cash is paid from the award, not from the account's available credit. */
    public function limitedByAvailableCredit(#[\SensitiveParameter] array $facts): bool
    {
        return false;
    }

    public function admit(#[\SensitiveParameter] array $facts, StudentAccount $account): void
    {
        if (in_array($facts['kind'], ['restore', 'void_check'], true)) {
            $source = PellCashPaymentRules::operation(new EntityId($facts['payment_id']))->value;
            $original = $account->sources($this->key())[$source] ?? null;
            if (
                $original === null || $original->facts['kind'] !== 'pay' ||
                $original->facts['award_id'] !== $facts['award_id'] ||
                $original->facts['source_id'] !== $facts['source_id'] ||
                self::restored($original->facts['payment_id'], $account) + $facts['minor'] > $original->facts['minor']
            ) {
                throw new DomainException(trans('Restore only the genuine outstanding original recipient payment.'));
            }
        }
        if ($facts['kind'] === 'return_program') {
            $credits = $account->sources('pell_receipt');
            foreach ($facts['credit_allocations'] as $row) {
                $id = PellReceipt::forAction(new EntityId($row['id']))->value;
                $original = $credits[$id] ?? null;
                if (
                    $original === null || $original->facts['award_id'] !== $facts['award_id'] ||
                    $original->facts['source_id'] !== $facts['source_id'] ||
                    $original->facts['minor'] !== $row['original_minor'] ||
                    $original->facts['counterpart'] !== $row['counterpart'] ||
                    PellCreditSource::returned($id, $account) + $row['amount_minor'] > $row['original_minor']
                ) {
                    throw new DomainException(trans('Reduce only the remaining genuine protected Pell credit.'));
                }
            }
        }
    }

    public function paymentDetails(#[\SensitiveParameter] array $facts): ?PaymentDetails
    {
        return match ($facts['kind']) {
            'void_check' => new PaymentDetails(PaymentMethod::Other, 'PELL.CHECK.VOID.' . $facts['movement_id']),
            'return_program' => new PaymentDetails(
                PaymentMethod::BankTransfer,
                'PELL.RETURN.' . $facts['movement_id'],
            ),
            default => null,
        };
    }

    public function entryLinks(string $operation, #[\SensitiveParameter] array $facts, StudentAccount $account): array
    {
        $links = ['pell_cash_payment_id' => $facts['payment_id'], 'pell_award_id' => $facts['award_id']];
        if ($facts['kind'] !== 'pay') {
            return [new PellCashReceipt($facts)->marker() => $facts['movement_id']] + $links;
        }
        return $links + ['returned_minor' => self::restored($facts['payment_id'], $account)];
    }

    public function journalIdentity(#[\SensitiveParameter] array $facts): ?JournalId
    {
        return new PellCashReceipt($facts)->journalId();
    }

    /** Amount of an original recipient payment already restored or voided on this account. */
    private static function restored(string $payment, StudentAccount $account): int
    {
        $restored = 0;
        foreach ($account->sources('pell_cash_receipt') as $other) {
            if (
                in_array($other->facts['kind'], ['restore', 'void_check'], true) &&
                $other->facts['payment_id'] === $payment
            ) {
                $restored += $other->facts['minor'];
            }
        }
        return $restored;
    }
}
