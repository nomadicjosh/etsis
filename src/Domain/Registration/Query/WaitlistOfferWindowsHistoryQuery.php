<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One bounded page of a term's seat offer window publications. */
final readonly class WaitlistOfferWindowsHistoryQuery implements Query
{
    public function __construct(
        public EntityId $term,
        public ?string $cursor = null,
    ) {
    }
}
