<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;

/** A page of opening positions. */
final readonly class OpeningPositionsQuery implements Query
{
    public function __construct(
        public string $currency,
        public ?string $after,
    ) {
    }
}
