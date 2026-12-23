<?php

declare(strict_types=1);

namespace Domain\Office\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of an office's delegates. */
final readonly class OfficeDelegatesQuery implements Query
{
    public function __construct(
        public EntityId $office,
        public ?EntityId $after = null,
    ) {
    }
}
