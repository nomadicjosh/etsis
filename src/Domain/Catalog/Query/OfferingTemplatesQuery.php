<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of offering templates. */
final readonly class OfferingTemplatesQuery implements Query
{
    public function __construct(
        public ?bool $active,
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
