<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An offering template's change history. */
final readonly class OfferingTemplateHistoryQuery implements Query
{
    public function __construct(
        public EntityId $template,
        public int $afterVersion = -1,
    ) {
    }
}
