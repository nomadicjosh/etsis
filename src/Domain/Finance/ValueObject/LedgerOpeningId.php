<?php

declare(strict_types=1);

namespace Domain\Finance\ValueObject;

use Codefy\Domain\Aggregate\AggregateId;
use Domain\Finance\LedgerOpening;
use Domain\Shared\ValueObject\EntityId;
use Qubus\ValueObjects\Identity\Ulid;

final class LedgerOpeningId extends Ulid implements AggregateId
{
    public function __construct(string $value)
    {
        $this->value = new EntityId($value)->value;
    }

    public static function fromString(string $value): self
    {
        return new self($value);
    }

    public function aggregateClassName(): string
    {
        return LedgerOpening::class;
    }
}
