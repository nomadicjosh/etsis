<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One course, program or section record with its edit revision. */
final readonly class CatalogRecordQuery implements Query
{
    public function __construct(
        public string $kind,
        public EntityId $id,
    ) {
    }
}
