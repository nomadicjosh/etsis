<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\HumanResources\Enum\HrLibraryKind;
use Domain\Shared\ValueObject\EntityId;

/** A page of HR setup definitions. */
final readonly class HrDefinitionsQuery implements Query
{
    public function __construct(
        public HrLibraryKind $kind,
        public string $search,
        public ?EntityId $after,
    ) {
    }
}
