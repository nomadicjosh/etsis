<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;

/** Review a time-review policy change. */
final readonly class ReviewTimePolicyQuery implements Query
{
    public function __construct(
        public array $rules,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
