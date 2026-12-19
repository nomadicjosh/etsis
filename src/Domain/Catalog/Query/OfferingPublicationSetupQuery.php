<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The current publication setup of a recorded offering plan; no binding is created. */
final readonly class OfferingPublicationSetupQuery implements Query
{
    public function __construct(
        public EntityId $operation,
    ) {
    }
}
