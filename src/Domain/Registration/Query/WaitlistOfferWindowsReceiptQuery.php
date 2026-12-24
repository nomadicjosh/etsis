<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Find a saved seat offer window publication by its reference. */
final readonly class WaitlistOfferWindowsReceiptQuery implements Query
{
    public function __construct(
        public EntityId $term,
        public EntityId $publication,
        public bool $compare = false,
    ) {
    }
}
