<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;

/** Confirms a hold placement was accepted with these details. */
final readonly class RestrictionPlacementReceiptQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $person,
        public string $code,
        public int $severity,
        public DateRange $dates,
        public bool $blocksStaff,
        #[\SensitiveParameter] public string $note,
        public EntityId $office,
    ) {
    }
}
