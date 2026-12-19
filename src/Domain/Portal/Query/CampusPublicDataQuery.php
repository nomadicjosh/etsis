<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Public terms, programs and news for the campus pages, optionally keeping one linked term. */
final readonly class CampusPublicDataQuery implements Query
{
    public function __construct(
        public ?EntityId $includeTerm = null,
    ) {
    }
}
