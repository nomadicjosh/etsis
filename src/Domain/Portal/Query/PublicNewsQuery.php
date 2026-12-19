<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of public campus news. */
final readonly class PublicNewsQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
