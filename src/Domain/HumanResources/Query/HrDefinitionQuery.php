<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\HumanResources\Enum\HrLibraryKind;
use Domain\Shared\ValueObject\EntityId;

/** One HR setup definition. */
final readonly class HrDefinitionQuery implements Query
{
    public function __construct(
        public HrLibraryKind $kind,
        public EntityId $id,
    ) {
    }
}
