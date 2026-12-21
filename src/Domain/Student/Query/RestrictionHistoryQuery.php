<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of a hold’s history. */
final readonly class RestrictionHistoryQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public ?string $cursor = null,
    ) {
    }
}
