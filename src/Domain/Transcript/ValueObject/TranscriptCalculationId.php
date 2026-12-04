<?php

declare(strict_types=1);

namespace Domain\Transcript\ValueObject;

use Codefy\Domain\Aggregate\AggregateId;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\TranscriptCalculationPublication;
use Qubus\ValueObjects\Identity\Ulid;

final class TranscriptCalculationId extends Ulid implements AggregateId
{
    public function __construct(?string $value = null)
    {
        $value ??= TranscriptCalculationPublication::ID;
        if ($value !== TranscriptCalculationPublication::ID) {
            throw new \InvalidArgumentException();
        }
        parent::__construct(new EntityId($value)->value);
    }

    public static function fromString(string $value): self
    {
        return new self($value);
    }

    public function aggregateClassName(): string
    {
        return TranscriptCalculationPublication::class;
    }
}
