<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Section defaults from an active template for a term; creates nothing. */
final readonly class OfferingTemplatePreparationQuery implements Query
{
    public function __construct(
        public EntityId $template,
        public int $version,
        public EntityId $term,
    ) {
    }
}
