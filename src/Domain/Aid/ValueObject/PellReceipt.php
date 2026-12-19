<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

/** Exact approved Pell source for an account credit; no cash receipt or institutional grant is inferred. */
final readonly class PellReceipt implements \JsonSerializable
{
    public function __construct(public array $facts)
    {
        LedgerSchema::keys($facts, [
            'award_id', 'event_id', 'action_id', 'source_id', 'account_id', 'minor',
            'currency', 'counterpart', 'posted_on',
        ]);
        foreach (['award_id', 'event_id', 'action_id', 'source_id', 'account_id'] as $key) {
            new EntityId($facts[$key]);
        }
        if ($facts['currency'] !== 'USD' || !is_int($facts['minor']) || $facts['minor'] < 1) {
            throw new \InvalidArgumentException();
        }
        new Money($facts['minor'], $facts['currency']);
        LedgerSchema::account($facts['counterpart']);
        EligibilityRules::date($facts['posted_on']);
    }

    /** The Finance posting source carrying these exact facts. */
    public function accountSource(): \Domain\Finance\ValueObject\AccountSource
    {
        return new \Domain\Finance\ValueObject\AccountSource('pell_receipt', $this->facts);
    }

    public function operation(): EntityId
    {
        return self::forAction(new EntityId($this->facts['action_id']));
    }

    public static function forAction(EntityId $action): EntityId
    {
        return DerivedIdentity::from($action, 'sis.pell.account_credit');
    }

    public function jsonSerialize(): array
    {
        return ['pell_receipt' => '[protected]'];
    }

    public function __debugInfo(): array
    {
        return $this->jsonSerialize();
    }

    public function __serialize(): array
    {
        throw new \LogicException(\Codefy\Framework\Helpers\trans(
            'Serialize only the protected Pell event through its store.'
        ));
    }
}
