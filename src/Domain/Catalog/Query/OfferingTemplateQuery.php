<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One offering template. */
final readonly class OfferingTemplateQuery implements Query
{
    public function __construct(
        public EntityId $template,
    ) {
    }
}
