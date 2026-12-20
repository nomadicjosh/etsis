<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of a transfer catalog record's children. */
final readonly class TransferCatalogChildrenQuery implements Query
{
    public function __construct(
        public string $kind,
        public EntityId $id,
        public ?EntityId $after = null,
    ) {
    }
}
