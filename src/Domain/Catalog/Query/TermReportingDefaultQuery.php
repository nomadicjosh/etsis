<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A term's default reporting group. */
final readonly class TermReportingDefaultQuery implements Query
{
    public function __construct(
        public EntityId $term,
    ) {
    }
}
