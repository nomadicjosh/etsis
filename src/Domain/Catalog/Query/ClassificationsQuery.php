<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of a classification category. */
final readonly class ClassificationsQuery implements Query
{
    public function __construct(
        public \Domain\Catalog\Enum\ClassificationKind $kind,
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
