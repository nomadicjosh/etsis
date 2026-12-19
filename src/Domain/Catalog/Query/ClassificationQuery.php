<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One classification with its edit revision. */
final readonly class ClassificationQuery implements Query
{
    public function __construct(
        public \Domain\Catalog\Enum\ClassificationKind $kind,
        public EntityId $id,
    ) {
    }
}
