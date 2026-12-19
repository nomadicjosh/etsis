<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A recorded drop policy publication by its reference. */
final readonly class DropPolicyReceiptQuery implements Query
{
    public function __construct(
        public EntityId $term,
        public EntityId $publication,
        public ?EntityId $section = null,
    ) {
    }
}
