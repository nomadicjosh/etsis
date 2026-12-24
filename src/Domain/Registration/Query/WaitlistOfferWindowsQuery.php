<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The current published waitlist seat offer windows for a term. */
final readonly class WaitlistOfferWindowsQuery implements Query
{
    public function __construct(
        public EntityId $term,
    ) {
    }
}
