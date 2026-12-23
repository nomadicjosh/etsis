<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;

/** Review the next page of opening positions. */
final readonly class ReviewOpeningPageQuery implements Query
{
    public function __construct(
        public string $currency,
        public int $size,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
