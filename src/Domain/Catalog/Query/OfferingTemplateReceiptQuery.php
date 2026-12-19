<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of an offering template change this staff member made. */
final readonly class OfferingTemplateReceiptQuery implements Query
{
    public function __construct(
        public EntityId $template,
        public EntityId $operation,
    ) {
    }
}
