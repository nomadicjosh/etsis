<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal the chosen course definitions and dates for publication review; nothing is recorded. */
final readonly class OfferingPublicationReviewQuery implements Query
{
    public function __construct(
        public EntityId $operation,
        public array $versions,
        #[\SensitiveParameter] public string $reason,
        public array $dates,
    ) {
    }
}
