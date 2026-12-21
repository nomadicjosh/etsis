<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A course's credit policy or a section's offered credits, with the revision staff edit against. */
final readonly class CreditSettingsQuery implements Query
{
    public function __construct(
        public string $kind,
        public EntityId $id,
    ) {
    }
}
