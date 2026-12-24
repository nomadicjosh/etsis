<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read back the publication confirmed under a reviewed proof. */
final readonly class WaitlistOfferWindowsPublicationQuery implements Query
{
    public function __construct(
        public EntityId $term,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
