<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;

/** Review starting an opening conversion. */
final readonly class ReviewOpeningStartQuery implements Query
{
    public function __construct(
        public string $currency,
        public array $input,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
