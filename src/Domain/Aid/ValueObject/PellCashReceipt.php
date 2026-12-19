<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;

final readonly class PellCashReceipt implements \JsonSerializable
{
    public static function fromAction(
        #[\SensitiveParameter] array $payment,
        #[\SensitiveParameter] array $action,
        string $event
    ): self {
        return new self(['kind' => $action['kind'],
            'movement_id' => $action['kind'] === 'pay' ? $payment['payment_id'] : $action['movement_id'],
            'payment_id' => $payment['payment_id'], 'event_id' => $event, 'award_id' => $payment['award_id'],
            'source_id' => $payment['source_id'], 'account_id' => $payment['account_id'],
            'minor' => $action['amount_minor'], 'currency' => 'USD', 'asset' => $action['asset'],
            'posted_on' => $action['posted_on'], 'credit_allocations' => $action['credit_allocations'] ?? []]);
    }

    public function __construct(#[\SensitiveParameter] public array $facts)
    {
        LedgerSchema::keys($facts, ['kind', 'movement_id', 'payment_id', 'event_id', 'award_id',
            'source_id', 'account_id',
            'minor', 'currency', 'asset', 'posted_on', 'credit_allocations']);
        foreach (['movement_id', 'payment_id', 'event_id', 'award_id', 'source_id', 'account_id'] as $key) {
            new EntityId($facts[$key]);
        }
        if (
            !in_array($facts['kind'], ['pay', 'restore', 'void_check', 'return_program'], true) ||
            $facts['kind'] === 'pay' && $facts['movement_id'] !== $facts['payment_id'] ||
            $facts['currency'] !== 'USD' || !is_int($facts['minor']) || $facts['minor'] < 1
        ) {
            throw new \InvalidArgumentException();
        }
        new Money($facts['minor'], 'USD');
        LedgerSchema::account($facts['asset']);
        EligibilityRules::date($facts['posted_on']);
        if ($facts['kind'] === 'return_program') {
            if (array_sum(PellCashProgramReturnRules::credits($facts['credit_allocations'])) !== $facts['minor']) {
                throw new \InvalidArgumentException();
            }
        } elseif ($facts['credit_allocations'] !== []) {
            throw new \InvalidArgumentException();
        }
    }

    /** The Finance posting source carrying these exact facts. */
    public function accountSource(): \Domain\Finance\ValueObject\AccountSource
    {
        return new \Domain\Finance\ValueObject\AccountSource('pell_cash_receipt', $this->facts);
    }

    public function operation(): EntityId
    {
        return $this->facts['kind'] === 'pay'
        ? PellCashPaymentRules::operation(new EntityId($this->facts['payment_id']))
        : \Domain\Shared\ValueObject\DerivedIdentity::from(
            new EntityId($this->facts['movement_id']),
            match ($this->facts['kind']) {
                'return_program' => 'sis.pell.program_return',
                'void_check' => 'sis.pell.check_void',
                default => 'sis.pell.cash_restoration',
            }
        );
    }

    public function type(): \Domain\Finance\Enum\EntryType
    {
        return in_array($this->facts['kind'], ['restore', 'void_check'], true) ? \Domain\Finance\Enum\EntryType::Payment
        : \Domain\Finance\Enum\EntryType::Refund;
    }

    /** A global journal head provides known bank-allocation uniqueness in the existing authoritative storage. */
    public function journalId(): ?\Domain\Finance\ValueObject\JournalId
    {
        return match ($this->facts['kind']) {
            'restore' => self::restorationJournalId(new EntityId($this->facts['movement_id'])),
            'void_check' => self::checkVoidJournalId(new EntityId($this->facts['movement_id'])),
            'return_program' => self::programReturnJournalId(new EntityId($this->facts['movement_id'])),
            default => null,
        };
    }

    public static function restorationJournalId(EntityId $movement): \Domain\Finance\ValueObject\JournalId
    {
        return new \Domain\Finance\ValueObject\JournalId(\Domain\Shared\ValueObject\DerivedIdentity::from(
            $movement,
            'sis.pell.cash_restoration_journal'
        )->value);
    }

    public static function programReturnJournalId(EntityId $movement): \Domain\Finance\ValueObject\JournalId
    {
        return new \Domain\Finance\ValueObject\JournalId(\Domain\Shared\ValueObject\DerivedIdentity::from(
            $movement,
            'sis.pell.program_return_journal'
        )->value);
    }

    public static function checkVoidJournalId(EntityId $movement): \Domain\Finance\ValueObject\JournalId
    {
        return new \Domain\Finance\ValueObject\JournalId(\Domain\Shared\ValueObject\DerivedIdentity::from(
            $movement,
            'sis.pell.check_void_journal'
        )->value);
    }

    public function marker(): string
    {
        return match ($this->facts['kind']) {
            'restore' => 'pell_cash_restoration_id',
            'void_check' => 'pell_cash_check_void_id',
            'return_program' => 'pell_program_return_id',
            default => 'pell_cash_payment_id',
        };
    }

    public function jsonSerialize(): array
    {
        return ['pell_cash_receipt' => '[protected]'];
    }

    public function __debugInfo(): array
    {
        return $this->jsonSerialize();
    }

    public function __serialize(): array
    {
        throw new \LogicException(
            \Codefy\Framework\Helpers\trans('Store the protected cash receipt through its journal.')
        );
    }
}
