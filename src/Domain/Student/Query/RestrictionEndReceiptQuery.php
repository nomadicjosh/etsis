<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** Confirms a hold end change was accepted with these details. */
final readonly class RestrictionEndReceiptQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public DateTimeImmutable $endsOn,
        public string $revision,
        public EntityId $operation,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
